<?php

namespace Tests\Unit;

use App\Services\Attachments\AttachmentFormat;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

final class AttachmentFormatTest extends TestCase
{
    private function inspect(string $name, string $bytes): string
    {
        return (new AttachmentFormat)->inspect(UploadedFile::fake()->createWithContent($name, $bytes));
    }

    public function test_supported_text_image_and_pdf_signatures(): void
    {
        $jpeg = base64_decode('/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAMCAgMCAgMDAwMEAwMEBQgFBQQEBQoHBwYIDAoMDAsKCwsNDhIQDQ4RDgsLEBYQERMUFRUVDA8XGBYUGBIUFRT/2wBDAQMEBAUEBQkFBQkUDQsNFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBT/wAARCAABAAEDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwD8qqKKKAP/2Q==');
        foreach ([
            ['jpg', $jpeg, 'image/jpeg'], ['JPEG', $jpeg, 'image/jpeg'],
            ['png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0XsAAAAASUVORK5CYII='), 'image/png'],
            ['gif', base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'), 'image/gif'],
            ['webp', base64_decode('UklGRiIAAABXRUJQVlA4IBYAAAAwAQCdASoBAAEADsD+JaQAA3AAAAAA'), 'image/webp'],
            ['pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\nxref\n0 1\n0000000000 65535 f \ntrailer\n<< /Size 1 >>\nstartxref\n29\n%%EOF\n", 'application/pdf'],
            ['TXT', 'A plain text report', 'text/plain'], ['log', 'Application ready', 'text/plain'],
            ['CSV', "name,total\nteam,4\n", 'text/csv'],
        ] as [$extension, $bytes, $mime]) {
            self::assertSame($mime, $this->inspect('Report.'.$extension, $bytes), $extension);
        }
    }

    public static function invalidFiles(): array
    {
        return [
            ['empty.txt', ''], ['../report.txt', 'sample'], ['..\\report.txt', 'sample'],
            ['issue.php.txt', 'sample'], ['CON.txt', 'sample'], ["report\u{202e}.txt", 'sample'],
            ['report.exe', 'sample'], ['index.html', '<html>'], ['figure.svg', '<svg/>'],
            ['note.txt', '<html>sample</html>'], ['note.txt', "<?php\n"], ['report.txt', "sample\0data"],
            ['report.pdf', 'plain text'], ['report.pdf', '%PDF-1.4'], ['report.png', 'plain text'],
            ['report.zip', 'sample'], ['report.docm', 'sample'], ['report.xlsx', 'sample'],
        ];
    }

    #[DataProvider('invalidFiles')]
    public function test_rejects_invalid_files(string $name, string $bytes): void
    {
        $this->expectException(ValidationException::class);
        $this->inspect($name, $bytes);
    }

    public function test_office_packages_require_matching_parts_and_reject_macro_content(): void
    {
        foreach ([
            ['docx', 'word/document.xml', 'wordprocessingml.document', 'document'],
            ['xlsx', 'xl/workbook.xml', 'spreadsheetml.sheet', 'workbook'],
            ['pptx', 'ppt/presentation.xml', 'presentationml.presentation', 'presentation'],
        ] as [$extension, $part, $kind, $root]) {
            $path = tempnam(sys_get_temp_dir(), 'sd-office-');
            $zip = new ZipArchive;
            $mime = 'application/vnd.openxmlformats-officedocument.'.$kind;
            $family = explode('.', $kind)[0];
            $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFromString('notes.txt', 'Generic archive fixture');
            $zip->close();
            try {
                $this->inspect('sample.'.$extension, file_get_contents($path));
                self::fail('Generic archive was accepted.');
            } catch (ValidationException $e) {
                self::assertArrayHasKey('file', $e->errors());
            }
            $zip->open($path);
            $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/'.$part.'" ContentType="'.$mime.'.main+xml"/></Types>');
            $zip->addFromString('_rels/.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="'.$part.'"/></Relationships>');
            $zip->addFromString($part, '<'.$root.' xmlns="http://schemas.openxmlformats.org/'.$family.'/2006/main"/>');
            $zip->close();
            self::assertSame($mime, $this->inspect('sample.'.$extension, file_get_contents($path)));
            try {
                $this->inspect('sample.'.($extension === 'xlsx' ? 'pptx' : 'xlsx'), file_get_contents($path));
                self::fail('Mismatched Office extension was accepted.');
            } catch (ValidationException $e) {
                self::assertArrayHasKey('file', $e->errors());
            }
            $zip->open($path);
            $zip->addFromString('parts/vbaProject.bin', 'fixture');
            $zip->close();
            try {
                $this->inspect('sample.'.$extension, file_get_contents($path));
                self::fail('Macro package was accepted.');
            } catch (ValidationException $e) {
                self::assertArrayHasKey('file', $e->errors());
            }
            unlink($path);
        }
    }

    public function test_partial_transport_is_rejected_even_for_recognizable_bytes(): void
    {
        $file = UploadedFile::fake()->createWithContent('log.txt', 'Truncated transport');
        $partial = new UploadedFile($file->getPathname(), 'log.txt', 'text/plain', UPLOAD_ERR_PARTIAL, true);
        $this->expectException(ValidationException::class);
        (new AttachmentFormat)->inspect($partial);
    }
}
