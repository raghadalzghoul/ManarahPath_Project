<?php

namespace App\Services\Resume;

use RuntimeException;
use Smalot\PdfParser\Parser;
use ZipArchive;

/**
 * Reads the text of an uploaded CV.
 *   PDF  → smalot/pdfparser (composer require smalot/pdfparser)
 *   DOCX → it is a ZIP: the text is in word/document.xml (no package needed)
 */
class ResumeTextExtractor
{
    /** @throws RuntimeException when the file can't be read */
    public function extract(string $absolutePath, string $extension): string
    {
        $text = match (strtolower($extension)) {
            'pdf' => $this->fromPdf($absolutePath),
            'docx' => $this->fromDocx($absolutePath),
            default => throw new RuntimeException("Unsupported file type: {$extension}"),
        };

        return $this->tidy($text);
    }

    private function fromPdf(string $path): string
    {
        return (new Parser)->parseFile($path)->getText();
    }

    private function fromDocx(string $path): string
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException('The DOCX file could not be opened.');
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if ($xml === false) {
            throw new RuntimeException('The DOCX file has no document text.');
        }

        // Paragraphs, line breaks and tabs → real new lines and spaces, then drop the XML.
        $xml = preg_replace(['/<\/w:p>/', '/<w:br\s*\/>/', '/<w:tab\s*\/>/'], ["\n", "\n", "\t"], $xml);

        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /** Clean spaces and empty lines, and keep a sensible maximum. */
    private function tidy(string $text): string
    {
        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', $text);
        $text = preg_replace('/\s*\n\s*/u', "\n", $text);
        $text = trim(preg_replace('/\n{3,}/', "\n\n", $text));

        return mb_substr($text, 0, (int) config('manarah.resume.max_text_chars'));
    }
}
