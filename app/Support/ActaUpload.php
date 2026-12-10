<?php

namespace App\Support;

class ActaUpload
{
    /** Extensiones alineadas al accept del formulario de actas. */
    public const EXTENSIONS = ['pdf', 'doc', 'docx', 'png', 'jpg', 'jpeg', 'webp'];

    /**
     * @return list<string>
     */
    public static function rules(bool $required = true): array
    {
        return [
            $required ? 'required' : 'nullable',
            'file',
            'max:25600', // 25 MB
            'extensions:'.implode(',', self::EXTENSIONS),
            'mimetypes:application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,image/png,image/jpeg,image/webp,application/octet-stream,application/zip',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(string $field = 'archivo'): array
    {
        return [
            "{$field}.required" => 'Seleccione un archivo de acta.',
            "{$field}.extensions" => 'Solo se admiten PDF, Word o imágenes (png, jpg, jpeg, webp).',
            "{$field}.mimetypes" => 'Solo se admiten PDF, Word o imágenes (png, jpg, jpeg, webp).',
            "{$field}.max" => 'El archivo no puede superar 25 MB.',
        ];
    }
}
