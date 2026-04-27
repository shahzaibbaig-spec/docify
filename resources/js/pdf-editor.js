import './bootstrap';
import Alpine from 'alpinejs';
import { fabric } from 'fabric';
import { PDFDocument } from 'pdf-lib';

window.Alpine = Alpine;
const pdfjsLib = window.pdfjsLib;
const DOCIFY_EDITOR_BUILD = '2026-04-26-pdfjs-local';

const emptyCanvasState = () => ({ version: '5.0.0', objects: [] });

const clone = (value) => JSON.parse(JSON.stringify(value));

const normalizePdfFontName = (fontName = '') => {
    const cleanName = fontName.toLowerCase();

    if (cleanName.includes('times') || cleanName.includes('serif')) {
        return 'Times New Roman';
    }

    if (cleanName.includes('courier') || cleanName.includes('mono')) {
        return 'Courier New';
    }

    if (cleanName.includes('arial')) {
        return 'Arial';
    }

    return 'Helvetica';
};

Alpine.data('pdfEditor', () => {
    let pdfDocument = null;

    return ({
    uploading: false,
    uploadProgress: 0,
    uploadError: '',
    processing: false,
    savingSession: false,
    dragOver: false,
    pdfLoaded: false,
    fileName: '',
    fileId: null,
    previewUrl: '',
    activeTool: 'select',
    activePage: 0,
    pages: [],
    fabricCanvas: null,
    maxUploadBytes: 10 * 1024 * 1024,
    csrfToken: '',
    routes: {
        upload: '',
        saveSession: '',
    },
    pageStates: {},
    pageSizes: {},
    pageTextItems: {},
    history: {},
    loadingCanvasState: false,
    autosaveTimer: null,
    imagePicker: null,
    statusMessage: '',

    get canUndo() {
        const pageHistory = this.history[this.activePage];
        return !!pageHistory && pageHistory.index > 0;
    },

    get canRedo() {
        const pageHistory = this.history[this.activePage];
        return !!pageHistory && pageHistory.index < pageHistory.stack.length - 1;
    },

    get hasAnyAnnotation() {
        return Object.values(this.pageStates).some(
            (state) => Array.isArray(state?.objects) && state.objects.length > 0
        );
    },

    init() {
        const config = window.DocifyEditor || {};
        this.maxUploadBytes = Number(config.maxUploadBytes || this.maxUploadBytes);
        this.routes.upload = config.routes?.upload || '';
        this.routes.saveSession = config.routes?.saveSession || '';
        this.csrfToken = config.csrf || '';
        const workerUrl = config.pdfWorkerUrl || '/vendor/pdfjs/pdf.worker.min.js';

        if (!pdfjsLib || !pdfjsLib.getDocument) {
            this.uploadError = `PDF renderer failed to initialize [${DOCIFY_EDITOR_BUILD}]. Please refresh the page.`;
            return;
        }

        pdfjsLib.GlobalWorkerOptions.workerSrc = workerUrl;

        this.imagePicker = this.$refs.imagePicker;
        this.initCanvas();
    },

    initCanvas() {
        this.fabricCanvas = new fabric.Canvas('annotation-canvas', {
            preserveObjectStacking: true,
            selection: true,
        });

        this.positionFabricWrapper();

        this.fabricCanvas.on('mouse:down', (event) => this.handleCanvasClick(event));
        this.fabricCanvas.on('object:added', () => this.onCanvasChanged());
        this.fabricCanvas.on('object:modified', () => this.onCanvasChanged());
        this.fabricCanvas.on('object:removed', () => this.onCanvasChanged());
    },

    positionFabricWrapper() {
        const wrapper = this.fabricCanvas?.wrapperEl;
        if (!wrapper) {
            return;
        }

        wrapper.style.position = 'absolute';
        wrapper.style.left = '0';
        wrapper.style.top = '0';
        wrapper.style.zIndex = '10';
        wrapper.style.background = 'transparent';
        wrapper.style.boxShadow = 'none';
    },

    onCanvasChanged() {
        if (this.loadingCanvasState || !this.pdfLoaded) {
            return;
        }

        this.saveCurrentPageState(true);
        this.scheduleSessionSave();
    },

    setTool(tool) {
        this.activeTool = tool;
        this.fabricCanvas.isDrawingMode = tool === 'draw' || tool === 'signature';

        if (this.fabricCanvas.isDrawingMode) {
            this.fabricCanvas.freeDrawingBrush.width = tool === 'signature' ? 3 : 2;
            this.fabricCanvas.freeDrawingBrush.color = tool === 'signature' ? '#111827' : '#2563eb';
        }
    },

    handleFileSelect(event) {
        const [file] = event.target.files;
        if (file) {
            this.uploadFile(file);
        }
    },

    handleDrop(event) {
        const [file] = event.dataTransfer.files;
        if (file) {
            this.uploadFile(file);
        }
    },

    uploadFile(file) {
        if (file.type !== 'application/pdf') {
            this.uploadError = 'Only PDF files are allowed.';
            return;
        }

        if (file.size > this.maxUploadBytes) {
            this.uploadError = `File exceeds the ${Math.round(this.maxUploadBytes / 1024 / 1024)}MB upload limit.`;
            return;
        }

        this.resetEditor();
        this.uploading = true;
        this.uploadError = '';
        this.statusMessage = 'Uploading PDF...';

        const formData = new FormData();
        formData.append('pdf', file);

        const request = new XMLHttpRequest();
        request.open('POST', this.routes.upload, true);
        request.setRequestHeader('X-CSRF-TOKEN', this.csrfToken);
        request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

        request.upload.onprogress = (event) => {
            if (event.lengthComputable) {
                this.uploadProgress = Math.round((event.loaded / event.total) * 100);
            }
        };

        request.onload = async () => {
            this.uploading = false;
            if (request.status < 200 || request.status >= 300) {
                try {
                    const payload = JSON.parse(request.responseText);
                    const firstError = payload.errors ? Object.values(payload.errors).flat()[0] : null;
                    this.uploadError = firstError || payload.message || 'Upload failed. Please try again.';
                } catch (_error) {
                    this.uploadError = 'Upload failed. Please try again.';
                }
                return;
            }

            try {
                const payload = JSON.parse(request.responseText);
                if (!payload.success) {
                    this.uploadError = payload.message || 'Upload failed.';
                    return;
                }

                this.fileId = payload.data.id;
                this.fileName = payload.data.original_name;
                this.previewUrl = payload.data.preview_url;
                await this.loadPdf(this.previewUrl);
            } catch (_error) {
                this.uploadError = 'Server returned an invalid upload response.';
            }
        };

        request.onerror = () => {
            this.uploading = false;
            this.uploadError = 'Network error during upload.';
        };

        request.send(formData);
    },

    async loadPdf(url) {
        this.processing = true;
        this.statusMessage = 'Rendering PDF pages...';

        try {
            const task = pdfjsLib.getDocument(url);
            pdfDocument = await task.promise;
            this.pages = [];
            this.pageStates = {};
            this.pageSizes = {};
            this.pageTextItems = {};
            this.history = {};

            for (let index = 0; index < pdfDocument.numPages; index += 1) {
                this.pages.push({
                    number: index + 1,
                    thumbnail: '',
                    hasAnnotations: false,
                });
                this.pageStates[index] = emptyCanvasState();
                this.history[index] = {
                    stack: [clone(emptyCanvasState())],
                    index: 0,
                };
            }

            this.activePage = 0;
            await this.renderPage(this.activePage);
            await this.renderThumbnails();

            this.pdfLoaded = true;
            this.statusMessage = 'PDF loaded.';
        } catch (error) {
            const reason = error?.message ? ` (${error.message})` : '';
            this.uploadError = `The uploaded file is not a valid PDF or could not be rendered${reason} [${DOCIFY_EDITOR_BUILD}].`;
            this.pdfLoaded = false;
        } finally {
            this.processing = false;
        }
    },

    async renderPage(pageIndex) {
        const page = await pdfDocument.getPage(pageIndex + 1);
        const viewport = page.getViewport({ scale: 1.4 });

        this.pageSizes[pageIndex] = { width: viewport.width, height: viewport.height };
        this.activePage = pageIndex;

        const pdfCanvas = this.$refs.pdfCanvas;
        pdfCanvas.width = viewport.width;
        pdfCanvas.height = viewport.height;

        await page.render({
            canvasContext: pdfCanvas.getContext('2d'),
            viewport,
        }).promise;

        await this.extractPageText(page, viewport, pageIndex);

        this.fabricCanvas.setWidth(viewport.width);
        this.fabricCanvas.setHeight(viewport.height);
        this.positionFabricWrapper();
        await this.loadPageState(pageIndex);
    },

    async extractPageText(page, viewport, pageIndex) {
        const textContent = await page.getTextContent();
        const styles = textContent.styles || {};

        this.pageTextItems[pageIndex] = textContent.items
            .filter((item) => item.str?.trim())
            .map((item) => {
                const transform = pdfjsLib.Util.transform(viewport.transform, item.transform);
                const fontSize = Math.hypot(transform[2], transform[3]) || Math.abs(transform[3]) || 16;
                const width = Math.max(item.width * viewport.scale, fontSize);
                const height = Math.max(item.height * viewport.scale, fontSize);
                const x = transform[4];
                const y = transform[5] - height;
                const style = styles[item.fontName] || {};

                return {
                    text: item.str,
                    x,
                    y,
                    width,
                    height,
                    fontSize,
                    fontFamily: normalizePdfFontName(style.fontFamily || item.fontName),
                };
            });
    },

    async renderThumbnails() {
        for (let i = 0; i < this.pages.length; i += 1) {
            const page = await pdfDocument.getPage(i + 1);
            const viewport = page.getViewport({ scale: 0.22 });
            const thumbCanvas = document.createElement('canvas');
            thumbCanvas.width = viewport.width;
            thumbCanvas.height = viewport.height;

            await page.render({
                canvasContext: thumbCanvas.getContext('2d'),
                viewport,
            }).promise;

            this.pages[i].thumbnail = thumbCanvas.toDataURL('image/jpeg', 0.85);
        }
    },

    async loadPage(pageIndex) {
        if (pageIndex === this.activePage) {
            return;
        }

        this.saveCurrentPageState(false);
        await this.renderPage(pageIndex);
    },

    async loadPageState(pageIndex) {
        const state = this.pageStates[pageIndex] || emptyCanvasState();
        this.loadingCanvasState = true;

        await new Promise((resolve) => {
            this.fabricCanvas.loadFromJSON(state, () => {
                this.fabricCanvas.renderAll();
                this.loadingCanvasState = false;
                resolve();
            });
        });
    },

    saveCurrentPageState(pushHistory) {
        const snapshot = this.fabricCanvas.toJSON();
        this.pageStates[this.activePage] = snapshot;
        this.pages[this.activePage].hasAnnotations = snapshot.objects.length > 0;

        if (!pushHistory) {
            return;
        }

        const pageHistory = this.history[this.activePage];
        pageHistory.stack = pageHistory.stack.slice(0, pageHistory.index + 1);
        pageHistory.stack.push(clone(snapshot));
        pageHistory.index += 1;
    },

    async undo() {
        const pageHistory = this.history[this.activePage];
        if (!pageHistory || pageHistory.index <= 0) {
            return;
        }

        pageHistory.index -= 1;
        this.pageStates[this.activePage] = clone(pageHistory.stack[pageHistory.index]);
        await this.loadPageState(this.activePage);
        this.pages[this.activePage].hasAnnotations = this.pageStates[this.activePage].objects.length > 0;
        this.scheduleSessionSave();
    },

    async redo() {
        const pageHistory = this.history[this.activePage];
        if (!pageHistory || pageHistory.index >= pageHistory.stack.length - 1) {
            return;
        }

        pageHistory.index += 1;
        this.pageStates[this.activePage] = clone(pageHistory.stack[pageHistory.index]);
        await this.loadPageState(this.activePage);
        this.pages[this.activePage].hasAnnotations = this.pageStates[this.activePage].objects.length > 0;
        this.scheduleSessionSave();
    },

    handleCanvasClick(event) {
        if (this.loadingCanvasState || !this.pdfLoaded) {
            return;
        }

        if (!['text', 'highlight', 'whiteout'].includes(this.activeTool)) {
            return;
        }

        if (event.target) {
            return;
        }

        const pointer = this.fabricCanvas.getPointer(event.e);

        if (this.activeTool === 'text') {
            this.addMatchedText(pointer);
            return;
        }

        const isHighlight = this.activeTool === 'highlight';
        const rect = new fabric.Rect({
            left: pointer.x - 60,
            top: pointer.y - 14,
            width: 120,
            height: 28,
            fill: isHighlight ? 'rgba(250, 204, 21, 0.45)' : '#ffffff',
            stroke: isHighlight ? 'rgba(250, 204, 21, 0.75)' : '#cbd5e1',
            strokeWidth: 1,
        });
        this.fabricCanvas.add(rect);
        this.fabricCanvas.setActiveObject(rect);
    },

    addMatchedText(pointer) {
        const matchedText = this.findTextAtPoint(pointer);

        if (matchedText) {
            const padding = 2;
            const whiteout = new fabric.Rect({
                left: matchedText.x - padding,
                top: matchedText.y - padding,
                width: matchedText.width + padding * 2,
                height: matchedText.height + padding * 2,
                fill: '#ffffff',
                strokeWidth: 0,
                selectable: true,
                evented: true,
            });
            const text = new fabric.IText(matchedText.text, {
                left: matchedText.x,
                top: matchedText.y,
                fill: '#111827',
                fontSize: matchedText.fontSize,
                fontFamily: matchedText.fontFamily,
            });

            this.fabricCanvas.add(whiteout);
            this.fabricCanvas.add(text);
            this.fabricCanvas.setActiveObject(text);
            text.enterEditing();
            return;
        }

        const text = new fabric.IText('Type text', {
            left: pointer.x,
            top: pointer.y,
            fill: '#111827',
            fontSize: 20,
            fontFamily: 'Helvetica',
        });
        this.fabricCanvas.add(text);
        this.fabricCanvas.setActiveObject(text);
        text.enterEditing();
    },

    findTextAtPoint(pointer) {
        const candidates = this.pageTextItems[this.activePage] || [];
        const hitPadding = 4;

        return candidates.find((item) => (
            pointer.x >= item.x - hitPadding
            && pointer.x <= item.x + item.width + hitPadding
            && pointer.y >= item.y - hitPadding
            && pointer.y <= item.y + item.height + hitPadding
        ));
    },

    triggerImagePicker() {
        this.imagePicker.click();
    },

    handleImageInput(event) {
        const [file] = event.target.files;
        if (!file) {
            return;
        }

        const reader = new FileReader();
        reader.onload = (loadEvent) => {
            fabric.Image.fromURL(loadEvent.target.result, (img) => {
                const maxWidth = this.fabricCanvas.getWidth() * 0.45;
                const maxHeight = this.fabricCanvas.getHeight() * 0.35;
                const scale = Math.min(maxWidth / img.width, maxHeight / img.height, 1);
                img.set({
                    left: 48,
                    top: 48,
                    scaleX: scale,
                    scaleY: scale,
                });
                this.fabricCanvas.add(img);
                this.fabricCanvas.setActiveObject(img);
            });
        };
        reader.readAsDataURL(file);
        event.target.value = '';
    },

    removeSelected() {
        const selected = this.fabricCanvas.getActiveObjects();
        if (!selected.length) {
            return;
        }

        selected.forEach((object) => this.fabricCanvas.remove(object));
        this.fabricCanvas.discardActiveObject();
        this.fabricCanvas.renderAll();
    },

    async exportPdf() {
        if (!this.fileId || !this.previewUrl) {
            return;
        }

        this.processing = true;
        this.statusMessage = 'Building edited PDF...';
        this.saveCurrentPageState(false);

        try {
            const originalBytes = await fetch(this.previewUrl).then((response) => response.arrayBuffer());
            const pdf = await PDFDocument.load(originalBytes);

            for (let i = 0; i < this.pages.length; i += 1) {
                const state = this.pageStates[i];
                if (!state || !state.objects?.length) {
                    continue;
                }

                const size = this.pageSizes[i];
                const overlayPng = await this.buildOverlayImage(state, size.width, size.height);
                const image = await pdf.embedPng(overlayPng);
                const page = pdf.getPage(i);
                const pageSize = page.getSize();

                page.drawImage(image, {
                    x: 0,
                    y: 0,
                    width: pageSize.width,
                    height: pageSize.height,
                });
            }

            const editedBytes = await pdf.save();
            const blob = new Blob([editedBytes], { type: 'application/pdf' });
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = `docify-edited-${this.fileName || 'document.pdf'}`;
            link.click();
            URL.revokeObjectURL(url);

            this.scheduleSessionSave();
            this.statusMessage = 'Edited PDF downloaded.';
        } catch (_error) {
            this.uploadError = 'Failed to export the edited PDF.';
        } finally {
            this.processing = false;
        }
    },

    async buildOverlayImage(state, width, height) {
        const canvasElement = document.createElement('canvas');
        const staticCanvas = new fabric.StaticCanvas(canvasElement, {
            width,
            height,
            backgroundColor: 'rgba(0,0,0,0)',
        });

        await new Promise((resolve) => {
            staticCanvas.loadFromJSON(state, () => {
                staticCanvas.renderAll();
                resolve();
            });
        });

        return staticCanvas.toDataURL({
            format: 'png',
            multiplier: 1,
            enableRetinaScaling: false,
        });
    },

    scheduleSessionSave() {
        if (!this.fileId || !this.routes.saveSession) {
            return;
        }

        if (this.autosaveTimer) {
            clearTimeout(this.autosaveTimer);
        }

        this.autosaveTimer = setTimeout(() => {
            this.saveSession();
        }, 1000);
    },

    async saveSession() {
        this.saveCurrentPageState(false);
        this.savingSession = true;

        try {
            await fetch(this.routes.saveSession, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    uploaded_file_id: this.fileId,
                    session_data: {
                        pages: this.pageStates,
                        updated_at: new Date().toISOString(),
                    },
                }),
            });
        } catch (_error) {
            // Session save failures should not block editing.
        } finally {
            this.savingSession = false;
        }
    },

    resetEditor() {
        this.uploadProgress = 0;
        this.uploadError = '';
        this.pdfLoaded = false;
        this.statusMessage = '';
        this.fileName = '';
        this.fileId = null;
        this.previewUrl = '';
        this.pages = [];
        pdfDocument = null;
        this.pageStates = {};
        this.pageSizes = {};
        this.pageTextItems = {};
        this.history = {};
        this.activePage = 0;
        this.fabricCanvas?.clear();
    },
    });
});

Alpine.start();
