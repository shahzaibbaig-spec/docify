<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PdfUploadRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $maxSize = (int) config('pdf.max_upload_size', 10485760);
        $maxSizeKb = (int) ceil($maxSize / 1024);
        
        return [
            'pdf' => [
                'required',
                'file',
                'mimes:pdf',
                'mimetypes:application/pdf,application/x-pdf',
                'max:' . $maxSizeKb,
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        $maxSize = config('pdf.max_upload_size', 10485760);
        $maxSizeMb = round($maxSize / 1048576, 1);
        
        return [
            'pdf.required' => 'Please select a PDF file to upload.',
            'pdf.file' => 'The uploaded file must be a valid file.',
            'pdf.mimes' => 'The file must be a PDF document.',
            'pdf.max' => 'The file size must not exceed ' . $maxSizeMb . 'MB.',
        ];
    }
}
