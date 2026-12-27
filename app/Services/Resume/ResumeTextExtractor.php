<?php

namespace App\Services\Resume;

use RuntimeException;
use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

/**
 * Reads the text of an uploaded CV.
 *   PDF  → smalot/pdfparser (composer require smalot/pdfparser)
 *   DOCX → it is a ZIP: the text is in word/document.xml (no package needed)
 *
 * Links hidden behind words (e.g. "GitHub" pointing to github.com/…/convene) are not part of
 * the visible text, so they are read separately and added at the end under "LINKS IN THE FILE".
 */
class ResumeTextExtractor
{
    private const MAX_LINKS = 30;

    /** @throws RuntimeException when the file can't be read */
    public function extract(string $absolutePath, string $extension): string
    {
        [$text, $links] = match (strtolower($extension)) {
            'pdf' => $this->fromPdf($absolutePath),
            'docx' => $this->fromDocx($absolutePath),
            default => throw new RuntimeException("Unsupported file type: {$extension}"),
        };

        $text = $this->tidy($text);

        // Only the links that are not already written in the text.
        $hidden = array_values(array_filter(
            $this->cleanLinks($links),
            fn ($link) => ! str_contains($text, preg_replace('#^https?://(www\.)?#', '', rtrim($link, '/')))
        ));

        if ($hidden) {
            $text .= "\n\nLINKS IN THE FILE (clickable, hidden behind words):\n- ".implode("\n- ", $hidden);
        }

        return mb_substr($text, 0, (int) config('manarah.resume.max_text_chars'));
    }

    /** @return array{0: string, 1: array<int, string>} */
    private function fromPdf(string $path): array
    {
        $document = (new Parser)->parseFile($path);

        return [$document->getText(), $this->pdfLinks($path, $document)];
    }

    /**
     * A PDF link is an "annotation": /URI (https://…) next to the page, not in the text.
     * 1) read them with the parser, 2) also search the raw file (works for most Word/Google Docs PDFs).
     */
    private function pdfLinks(string $path, $document): array
    {
        $links = [];

        try {
            foreach ($document->getObjectsByType('Annot') as $annotation) {
                $action = $annotation->get('A');
                $uri = method_exists($action, 'get') ? $action->get('URI') : null;
                if ($uri && method_exists($uri, 'getContent')) {
                    $links[] = (string) $uri->getContent();
                }
            }
        } catch (Throwable) {
            // Not every PDF has readable annotations: the raw search below still runs.
        }

        $raw = (string) @file_get_contents($path);

        // /URI (https://…)
        preg_match_all('/\/URI\s*\(([^)]+)\)/', $raw, $plain);
        // /URI <68747470…>  (the same link written in hexadecimal)
        preg_match_all('/\/URI\s*<([0-9A-Fa-f\s]+)>/', $raw, $hex);

        return array_merge(
            $links,
            $plain[1],
            array_map(fn ($value) => (string) hex2bin(preg_replace('/\s+/', '', $value)), $hex[1]),
        );
    }

    /**
     * DOCX: a link is <w:hyperlink r:id="rId5">…text…</w:hyperlink>, and rId5 → URL is in
     * word/_rels/document.xml.rels. The URL is written right after its words: "GitHub (https://…)".
     *
     * @return array{0: string, 1: array<int, string>}
     */
    private function fromDocx(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException('The DOCX file could not be opened.');
        }

        $xml = $zip->getFromName('word/document.xml');
        $rels = (string) $zip->getFromName('word/_rels/document.xml.rels');
        $zip->close();

        if ($xml === false) {
            throw new RuntimeException('The DOCX file has no document text.');
        }

        // rId → URL
        preg_match_all('/<Relationship\b[^>]*\bId="([^"]+)"[^>]*\bTarget="([^"]+)"[^>]*\/?>/i', $rels, $found, PREG_SET_ORDER);
        $targets = [];
        foreach ($found as [, $id, $target]) {
            $targets[$id] = html_entity_decode($target, ENT_QUOTES | ENT_XML1, 'UTF-8');
        }

        $links = [];
        $xml = preg_replace_callback(
            '/<w:hyperlink\b[^>]*\br:id="([^"]+)"[^>]*>(.*?)<\/w:hyperlink>/s',
            function ($match) use ($targets, &$links) {
                $url = $targets[$match[1]] ?? null;
                if (! $url) {
                    return $match[2];
                }
                $links[] = $url;

                return $match[2].'<w:t> ('.htmlspecialchars($url, ENT_XML1).')</w:t>';
            },
            $xml
        );

        // Paragraphs, line breaks and tabs → real new lines and spaces, then drop the XML.
        $xml = preg_replace(['/<\/w:p>/', '/<w:br\s*\/>/', '/<w:tab\s*\/>/'], ["\n", "\n", "\t"], $xml);

        return [html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8'), $links];
    }

    /** Web links only (no email or phone), without duplicates. */
    private function cleanLinks(array $links): array
    {
        $clean = [];

        foreach ($links as $link) {
            $link = trim(str_replace(['\\(', '\\)', '\\\\'], ['(', ')', '\\'], $link)); // PDF string escapes
            if (preg_match('#^https?://\S+$#i', $link)) {
                $clean[strtolower(rtrim($link, '/'))] = rtrim($link, '/');
            }
        }

        return array_slice(array_values($clean), 0, self::MAX_LINKS);
    }

    /** Clean spaces and empty lines. */
    private function tidy(string $text): string
    {
        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', $text);
        $text = preg_replace('/\s*\n\s*/u', "\n", $text);

        return trim(preg_replace('/\n{3,}/', "\n\n", $text));
    }
}
