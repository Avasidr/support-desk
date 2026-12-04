<?php

namespace App\Services\Attachments;

use Closure;
use Illuminate\Validation\ValidationException;
use XMLReader;
use ZipArchive;

/** Inspect package parts without extracting files to storage. */
final class OfficePackage
{
    private const FORMATS = [
        'docx' => ['word/document.xml', 'wordprocessingml.document', 'document'],
        'xlsx' => ['xl/workbook.xml', 'spreadsheetml.sheet', 'workbook'],
        'pptx' => ['ppt/presentation.xml', 'presentationml.presentation', 'presentation'],
    ];

    public function inspect(string $path, string $extension, string $detected): string
    {
        [$part, $kind, $root] = self::FORMATS[$extension];
        $mime = 'application/vnd.openxmlformats-officedocument.'.$kind;
        $zip = new ZipArchive;
        if (! in_array($detected, [$mime, 'application/zip', 'application/x-zip-compressed'], true)
            || $zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            $this->reject();
        }
        try {
            if ($zip->numFiles > 2048) {
                $this->reject();
            }
            $total = 0;
            $seen = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                $name = strtolower($entry['name']);
                $total += $entry['size'];
                if ($total > 64 * 1024 * 1024 || $entry['encryption_method'] !== ZipArchive::EM_NONE
                    || isset($seen[$name]) || preg_match('~(?:^/|\\\\|(?:^|/)\.\.(?:/|$)|vba|macrosheet|activex|embeddings/|\.(?:bin|exe|dll|js|vbs|html?|svg)$)~', $name)) {
                    $this->reject();
                }
                $seen[$name] = true;
            }

            $declarations = [];
            $this->inspectXml($zip, '[Content_Types].xml', 512 * 1024, 'Types', ['http://schemas.openxmlformats.org/package/2006/content-types'], function (XMLReader $node) use (&$declarations, $part) {
                $type = $node->getAttribute('ContentType') ?? '';
                if (preg_match('/macro|vba|activex|oleobject/i', $type)) {
                    $this->reject();
                }
                if ($node->namespaceURI === 'http://schemas.openxmlformats.org/package/2006/content-types'
                    && $node->depth === 1 && $node->localName === 'Override' && $node->getAttribute('PartName') === '/'.$part) {
                    $declarations[] = $type;
                }
            });

            $targets = [];
            $relationshipNamespace = 'http://schemas.openxmlformats.org/package/2006/relationships';
            $this->inspectXml($zip, '_rels/.rels', 512 * 1024, 'Relationships', [$relationshipNamespace], function (XMLReader $rel) use (&$targets, $relationshipNamespace) {
                if ($rel->depth === 1 && $rel->localName === 'Relationship' && $rel->namespaceURI === $relationshipNamespace
                    && in_array($rel->getAttribute('Type'), ['http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument', 'http://purl.oclc.org/ooxml/officeDocument/relationships/officeDocument'], true)) {
                    $targets[] = $rel->getAttribute('TargetMode') === 'External' ? '' : ltrim($rel->getAttribute('Target') ?? '', '/');
                }
            });
            if ($declarations !== [$mime.'.main+xml'] || $targets !== [$part]) {
                $this->reject();
            }
            $family = explode('.', $kind)[0];
            $this->inspectXml($zip, $part, 8 * 1024 * 1024, $root, ["http://schemas.openxmlformats.org/$family/2006/main", "http://purl.oclc.org/ooxml/$family/main"]);

            return $mime;
        } finally {
            $zip->close();
        }
    }

    private function inspectXml(ZipArchive $zip, string $name, int $limit, string $root, array $namespaces, ?Closure $inspect = null): void
    {
        $stat = $zip->statName($name);
        if (! $stat || $stat['size'] < 1 || $stat['size'] > $limit) {
            $this->reject();
        }
        $bytes = $zip->getFromName($name, $limit);
        if ($bytes === false || strlen($bytes) !== $stat['size'] || str_contains($bytes, "\0")
            || stripos($bytes, '<!DOCTYPE') !== false || crc32($bytes) !== $stat['crc']) {
            $this->reject();
        }
        $previous = libxml_use_internal_errors(true);
        $xml = new XMLReader;
        try {
            libxml_clear_errors();
            $xml->XML($bytes, null, LIBXML_NONET | LIBXML_COMPACT);
            $elements = 0;
            while ($xml->read()) {
                if ($xml->nodeType === XMLReader::DOC_TYPE) {
                    $this->reject();
                }
                if ($xml->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }
                if (++$elements > 250000 || $xml->depth > 128 || ($xml->depth === 0
                    && ($xml->localName !== $root || ! in_array($xml->namespaceURI, $namespaces, true)))) {
                    $this->reject();
                }
                if ($inspect !== null) {
                    $inspect($xml);
                }
            }
            if ($elements === 0 || libxml_get_last_error() !== false) {
                $this->reject();
            }
        } finally {
            $xml->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function reject(): never
    {
        throw ValidationException::withMessages(['file' => 'Invalid or unsupported Office package.']);
    }
}
