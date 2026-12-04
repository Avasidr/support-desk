<?php

namespace App\Services\Attachments;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class AttachmentFormat
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    private const IMAGES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
        'webp' => 'image/webp', 'gif' => 'image/gif',
    ];

    public function inspect(UploadedFile $file): string
    {
        $name = $file->getClientOriginalName();
        if (! $file->isValid() || $file->getClientOriginalPath() !== $name || strlen($name) > 240
            || ! preg_match('/\A[\pL\pN][\pL\pM\pN _()-]*\.[a-z0-9]+\z/iu', $name)
            || preg_match('/^(?:con|prn|aux|nul|com[1-9]|lpt[1-9])\./i', $name)) {
            $this->reject();
        }

        $path = $file->getPathname();
        $size = filesize($path);
        if (! $size || $size > self::MAX_BYTES) {
            $this->reject();
        }

        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (in_array($extension, ['docx', 'xlsx', 'pptx'], true)) {
            return (new OfficePackage)->inspect($path, $extension, $mime);
        }

        $bytes = file_get_contents($path);
        if (isset(self::IMAGES[$extension])) {
            $complete = match ($extension) {
                'jpg', 'jpeg' => str_ends_with($bytes, "\xff\xd9"),
                'png' => str_ends_with($bytes, "\0\0\0\0IEND\xaeB\x60\x82"),
                'gif' => str_ends_with($bytes, ';'),
                'webp' => strlen($bytes) >= 12 && unpack('V', substr($bytes, 4, 4))[1] + 8 === $size,
            };
            if ($complete && $mime === self::IMAGES[$extension] && (@getimagesize($path)['mime'] ?? null) === $mime) {
                return $mime;
            }
        }

        if ($extension === 'pdf' && $mime === 'application/pdf' && str_starts_with($bytes, '%PDF-')
            && preg_match('/startxref\s+\d+\s+%%EOF\s*\z/D', substr($bytes, -1024))) {
            return $mime;
        }

        if (in_array($extension, ['txt', 'log', 'csv'], true)
            && (in_array($mime, ['text/plain', 'text/csv', 'application/csv'], true) || ($size === 1 && $mime === 'application/octet-stream'))
            && mb_check_encoding($bytes, 'UTF-8') && preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $bytes) === 0
            && preg_match('/(?:<\?(?:php|=)|<!doctype\s+html|<\/?[a-z][\w:-]*(?:\s|\/?>)|^[ \t]*(?:#!|@echo[ \t]+off))/im', $bytes) === 0) {
            return $extension === 'csv' ? 'text/csv' : 'text/plain';
        }

        $this->reject();
    }

    private function reject(): never
    {
        throw ValidationException::withMessages(['file' => 'Invalid file name, size or content.']);
    }
}
