<?php

declare(strict_types=1);

namespace App\Dtos;

final class CreateFileDto
{
    private const ALLOWED_TYPES = ['pdf', 'xlsx', 'xls', 'csv', 'doc', 'docx', 'png', 'jpg', 'jpeg', 'gif'];
    private const MAX_SIZE = 10 * 1024 * 1024;

    /**
     * Extension → detected-MIME allowlist. finfo_file() reports OOXML as a zip
     * and legacy Office as CDF, so those map by container type.
     */
    private const MIME_BY_EXTENSION = [
        'pdf' => ['application/pdf'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'gif' => ['image/gif'],
        'csv' => ['text/plain', 'text/csv', 'application/csv'],
        'xlsx' => ['application/zip', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'docx' => ['application/zip', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/CDFV2'],
        'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2'],
    ];

    public function __construct(
        public readonly ?string $originalName = null,
        public readonly ?string $tmpPath = null,
        public readonly ?string $mimeType = null,
        public readonly int $size = 0,
        public readonly ?string $extension = null,
        public readonly int $uploadError = UPLOAD_ERR_OK,
        public readonly ?string $description = null,
    ) {}

    public function validate(): array
    {
        $errors = [];

        if ($this->uploadError !== UPLOAD_ERR_OK) {
            $errors['file'] = 'อัปโหลดไฟล์ไม่สำเร็จ กรุณาลองใหม่';
            return $errors;
        }

        if ($this->size <= 0) {
            $errors['file'] = 'ไฟล์ว่างเปล่า';
            return $errors;
        }

        if ($this->size > self::MAX_SIZE) {
            $errors['file'] = 'ไฟล์ขนาดเกิน 10 MB';
            return $errors;
        }

        if ($this->extension === null || !in_array(strtolower($this->extension), self::ALLOWED_TYPES, true)) {
            $errors['file'] = 'ประเภทไฟล์ไม่รองรับ (รองรับ: pdf, xlsx, xls, csv, doc, docx, png, jpg, jpeg, gif)';
            return $errors;
        }

        // Content sniffing: a .png that is really a PHP script or HTML page
        // must be rejected even though the extension is allowed.
        if (!$this->detectedMimeAllowed()) {
            $errors['file'] = 'เนื้อหาไฟล์ไม่ตรงกับประเภทไฟล์';
        }

        return $errors;
    }

    private function detectedMimeAllowed(): bool
    {
        if ($this->tmpPath === null || !is_file($this->tmpPath)) {
            return false;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo === false) {
            return false;
        }
        $detected = finfo_file($finfo, $this->tmpPath);
        finfo_close($finfo);

        if ($detected === false || $detected === '') {
            return false;
        }

        $allowed = self::MIME_BY_EXTENSION[strtolower((string) $this->extension)] ?? [];

        return in_array(strtolower($detected), array_map('strtolower', $allowed), true);
    }

    public static function fromUpload(): self
    {
        $file = $_FILES['file'] ?? null;
        if ($file === null) {
            return new self(uploadError: UPLOAD_ERR_NO_FILE);
        }

        $originalName = $file['name'] ?? '';
        $extension = pathinfo($originalName, PATHINFO_EXTENSION);
        $description = trim((string) ($_POST['description'] ?? ''));

        return new self(
            originalName: $originalName,
            tmpPath: $file['tmp_name'] ?? null,
            mimeType: $file['type'] ?? null,
            size: (int) ($file['size'] ?? 0),
            extension: $extension !== '' ? strtolower($extension) : null,
            uploadError: (int) ($file['error'] ?? UPLOAD_ERR_OK),
            description: $description !== '' ? $description : null,
        );
    }

    public function allowedTypes(): array
    {
        return self::ALLOWED_TYPES;
    }
}
