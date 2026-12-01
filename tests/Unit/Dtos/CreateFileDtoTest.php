<?php

declare(strict_types=1);

namespace Tests\Unit\Dtos;

use App\Dtos\CreateFileDto;
use PHPUnit\Framework\TestCase;

class CreateFileDtoTest extends TestCase
{
    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    private function makeTempFile(string $content, string $extension): string
    {
        $path = tempnam(sys_get_temp_dir(), 'fdupload') . '.' . $extension;
        file_put_contents($path, $content);
        $this->tempFiles[] = $path;

        return $path;
    }

    private function makeDto(
        int $size = 1024,
        string $extension = 'pdf',
        int $uploadError = UPLOAD_ERR_OK,
        ?string $tmpPath = null,
    ): CreateFileDto {
        return new CreateFileDto(
            originalName: 'test.' . $extension,
            tmpPath: $tmpPath ?? $this->makeTempFile('%PDF-1.4 test', $extension),
            mimeType: 'application/pdf',
            size: $size,
            extension: $extension,
            uploadError: $uploadError,
        );
    }

    public function testValidFileReturnsNoErrors(): void
    {
        $dto = $this->makeDto();
        $this->assertEmpty($dto->validate());
    }

    public function testFileTooLargeReturnsError(): void
    {
        $dto = $this->makeDto(size: 15 * 1024 * 1024);
        $errors = $dto->validate();
        $this->assertArrayHasKey('file', $errors);
        $this->assertStringContainsString('10 MB', $errors['file']);
    }

    public function testInvalidExtensionReturnsError(): void
    {
        $dto = $this->makeDto(extension: 'exe');
        $errors = $dto->validate();
        $this->assertArrayHasKey('file', $errors);
        $this->assertStringContainsString('ประเภทไฟล์ไม่รองรับ', $errors['file']);
    }

    public function testUploadErrorReturnsError(): void
    {
        $dto = $this->makeDto(uploadError: UPLOAD_ERR_PARTIAL);
        $errors = $dto->validate();
        $this->assertArrayHasKey('file', $errors);
        $this->assertStringContainsString('อัปโหลดไฟล์ไม่สำเร็จ', $errors['file']);
    }

    public function testAllAllowedTypes(): void
    {
        $dto = $this->makeDto();
        $expected = ['pdf', 'xlsx', 'xls', 'csv', 'doc', 'docx', 'png', 'jpg', 'jpeg', 'gif'];
        $this->assertSame($expected, $dto->allowedTypes());
    }

    public function testExactMaxSizeIsAllowed(): void
    {
        $dto = $this->makeDto(size: 10 * 1024 * 1024);
        $this->assertEmpty($dto->validate());
    }

    public function testOneByteOverMaxIsRejected(): void
    {
        $dto = $this->makeDto(size: 10 * 1024 * 1024 + 1);
        $this->assertArrayHasKey('file', $dto->validate());
    }

    public function testNullExtensionIsRejected(): void
    {
        $dto = new CreateFileDto(
            originalName: 'noext',
            tmpPath: $this->makeTempFile('x', 'txt'),
            mimeType: 'text/plain',
            size: 100,
            extension: null,
            uploadError: UPLOAD_ERR_OK,
        );
        $this->assertArrayHasKey('file', $dto->validate());
    }

    public function testEmptyFileIsRejected(): void
    {
        $dto = $this->makeDto(size: 0);
        $errors = $dto->validate();
        $this->assertArrayHasKey('file', $errors);
        $this->assertStringContainsString('ว่างเปล่า', $errors['file']);
    }

    public function testContentMismatchIsRejected(): void
    {
        // A .png extension whose bytes are really a PDF.
        $dto = $this->makeDto(extension: 'png', tmpPath: $this->makeTempFile('%PDF-1.4 fake', 'png'));
        $errors = $dto->validate();
        $this->assertArrayHasKey('file', $errors);
        $this->assertStringContainsString('ไม่ตรงกับประเภท', $errors['file']);
    }

    public function testScriptDisguisedAsImageIsRejected(): void
    {
        $dto = $this->makeDto(extension: 'jpg', tmpPath: $this->makeTempFile("<?php system(\$_GET['c']); ?>", 'jpg'));
        $this->assertArrayHasKey('file', $dto->validate());
    }

    public function testMissingTmpFileIsRejected(): void
    {
        $dto = $this->makeDto(tmpPath: '/nonexistent/path/file.pdf');
        $this->assertArrayHasKey('file', $dto->validate());
    }

    public function testPngContentPassesForPngExtension(): void
    {
        // Minimal valid PNG header bytes.
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        $dto = $this->makeDto(extension: 'png', tmpPath: $this->makeTempFile($png, 'png'));
        $this->assertEmpty($dto->validate());
    }

    public function testCsvContentPassesForCsvExtension(): void
    {
        $dto = $this->makeDto(extension: 'csv', tmpPath: $this->makeTempFile("a,b,c\n1,2,3\n", 'csv'));
        $this->assertEmpty($dto->validate());
    }
}