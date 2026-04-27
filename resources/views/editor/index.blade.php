<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Docify Live PDF Editor</title>
    <script src="{{ asset('vendor/pdfjs/pdf.min.js') }}"></script>
    @vite(['resources/css/app.css', 'resources/js/pdf-editor.js'])
    <script>
        window.DocifyEditor = {
            csrf: "{{ csrf_token() }}",
            maxUploadBytes: {{ (int) config('pdf.max_upload_size', 10485760) }},
            pdfWorkerUrl: "{{ asset('vendor/pdfjs/pdf.worker.min.js') }}",
            routes: {
                upload: "{{ route('editor.upload') }}",
                saveSession: "{{ route('editor.session.save') }}"
            }
        };
    </script>
</head>
<body class="bg-slate-100 text-slate-900">
    <div x-data="pdfEditor()" class="min-h-screen">
        <header class="sticky top-0 z-40 border-b border-slate-200 bg-white/95 backdrop-blur">
            <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-3 sm:px-6">
                <div class="flex items-center gap-3">
                    <a href="{{ route('home') }}" class="rounded-lg px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100">
                        Back
                    </a>
                    <div class="h-6 w-px bg-slate-200"></div>
                    <div>
                        <p class="text-xs uppercase tracking-widest text-slate-500">Docify</p>
                        <h1 class="text-base font-semibold sm:text-lg">Live PDF Editor</h1>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <p x-show="fileName" x-text="fileName" class="hidden max-w-xs truncate text-sm text-slate-600 sm:block"></p>
                    <button
                        @click="exportPdf"
                        :disabled="!pdfLoaded"
                        class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        Download PDF
                    </button>
                </div>
            </div>
        </header>

        <main class="mx-auto grid max-w-7xl gap-4 px-4 py-4 sm:px-6 lg:grid-cols-[220px_1fr]">
            <aside class="order-2 rounded-2xl border border-slate-200 bg-white lg:order-1">
                <div class="border-b border-slate-200 px-4 py-3">
                    <h2 class="text-sm font-semibold text-slate-700">Page Thumbnails</h2>
                </div>

                <div x-show="!pdfLoaded" class="px-4 py-8 text-sm text-slate-500">
                    Upload a PDF to see page thumbnails.
                </div>

                <div x-show="pdfLoaded" class="grid max-h-[70vh] grid-cols-2 gap-3 overflow-auto p-3 lg:grid-cols-1">
                    <template x-for="(page, index) in pages" :key="`thumb-${index}`">
                        <button
                            @click="loadPage(index)"
                            :class="activePage === index ? 'ring-2 ring-indigo-500' : 'ring-1 ring-slate-200'"
                            class="overflow-hidden rounded-xl bg-white text-left transition hover:ring-indigo-300"
                        >
                            <img x-show="page.thumbnail" :src="page.thumbnail" alt="Page thumbnail" class="h-auto w-full object-cover">
                            <div class="flex items-center justify-between px-2 py-2 text-xs text-slate-600">
                                <span x-text="`Page ${index + 1}`"></span>
                                <span x-show="page.hasAnnotations" class="rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700">Edited</span>
                            </div>
                        </button>
                    </template>
                </div>
            </aside>

            <section class="order-1 space-y-4 lg:order-2">
                <div class="rounded-2xl border border-slate-200 bg-white p-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <button @click="setTool('text')" :class="activeTool === 'text' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700'" class="rounded-lg px-3 py-2 text-sm font-medium">Add Text</button>
                        <button @click="triggerImagePicker" class="rounded-lg bg-slate-100 px-3 py-2 text-sm font-medium text-slate-700">Add Image</button>
                        <button @click="setTool('draw')" :class="activeTool === 'draw' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700'" class="rounded-lg px-3 py-2 text-sm font-medium">Draw</button>
                        <button @click="setTool('highlight')" :class="activeTool === 'highlight' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700'" class="rounded-lg px-3 py-2 text-sm font-medium">Highlight</button>
                        <button @click="setTool('whiteout')" :class="activeTool === 'whiteout' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700'" class="rounded-lg px-3 py-2 text-sm font-medium">Whiteout</button>
                        <button @click="setTool('signature')" :class="activeTool === 'signature' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700'" class="rounded-lg px-3 py-2 text-sm font-medium">Signature</button>
                        <button @click="undo" :disabled="!canUndo" class="rounded-lg bg-slate-100 px-3 py-2 text-sm font-medium text-slate-700 disabled:opacity-40">Undo</button>
                        <button @click="redo" :disabled="!canRedo" class="rounded-lg bg-slate-100 px-3 py-2 text-sm font-medium text-slate-700 disabled:opacity-40">Redo</button>
                        <button @click="removeSelected" class="rounded-lg bg-rose-50 px-3 py-2 text-sm font-medium text-rose-700">Delete</button>
                    </div>
                    <input x-ref="imagePicker" type="file" accept="image/*" @change="handleImageInput" class="hidden">
                </div>

                <div x-show="!pdfLoaded" class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
                    <p class="mb-6 text-lg font-semibold text-slate-800">Upload a PDF to start editing</p>
                    <div
                        @dragover.prevent="dragOver = true"
                        @dragleave.prevent="dragOver = false"
                        @drop.prevent="dragOver = false; handleDrop($event)"
                        :class="dragOver ? 'border-indigo-400 bg-indigo-50' : 'border-slate-300 bg-slate-50'"
                        class="mx-auto max-w-xl rounded-2xl border-2 border-dashed p-8 transition"
                    >
                        <p class="text-sm text-slate-600">Drop a PDF file here, or browse from your device.</p>
                        <label class="mt-4 inline-flex cursor-pointer items-center rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">
                            Choose PDF
                            <input type="file" accept="application/pdf,.pdf" @change="handleFileSelect($event)" class="hidden">
                        </label>
                        <p class="mt-3 text-xs text-slate-500">Max upload: {{ round(config('pdf.max_upload_size', 10485760) / 1024 / 1024) }}MB</p>
                    </div>

                    <div x-show="uploading" class="mx-auto mt-6 max-w-xl">
                        <div class="mb-2 flex justify-between text-xs text-slate-600">
                            <span>Uploading...</span>
                            <span x-text="`${uploadProgress}%`"></span>
                        </div>
                        <div class="h-2 rounded-full bg-slate-200">
                            <div class="h-full rounded-full bg-indigo-600 transition-all" :style="`width: ${uploadProgress}%`"></div>
                        </div>
                    </div>

                    <p x-show="uploadError" x-text="uploadError" class="mt-4 rounded-lg bg-rose-50 px-4 py-2 text-sm text-rose-700"></p>
                </div>

                <div x-show="pdfLoaded" class="rounded-2xl border border-slate-200 bg-white p-4">
                    <div class="mb-3 flex items-center justify-between text-sm text-slate-600">
                        <p x-text="`Page ${activePage + 1} of ${pages.length}`"></p>
                        <div class="flex items-center gap-2">
                            <p x-show="savingSession" class="text-xs text-slate-500">Saving session...</p>
                            <p x-show="statusMessage" x-text="statusMessage" class="text-xs text-slate-500"></p>
                        </div>
                    </div>

                    <div class="overflow-auto rounded-xl bg-slate-100 p-3">
                        <div class="relative mx-auto w-fit">
                            <canvas x-ref="pdfCanvas" id="pdf-canvas" class="rounded-lg shadow"></canvas>
                            <canvas id="annotation-canvas" class="absolute left-0 top-0"></canvas>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <div x-show="processing" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/55" style="display: none;">
            <div class="rounded-xl bg-white px-6 py-4 text-sm font-medium text-slate-700">Processing...</div>
        </div>
    </div>
</body>
</html>
