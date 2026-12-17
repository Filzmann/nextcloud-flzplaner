<?php

declare(strict_types=1);

namespace OCA\FlzPlaner\Service;

/**
 * Zweck: Minimaler, dependency-freier PDF-1.4-Writer (Helvetica/WinAnsi, A4 hoch)
 * für den Export „Alle meine Einsätze".
 *
 * Vertrag:
 * - Ein Seitentext besteht aus Textzeilen; Spalten werden vom Aufrufer vorm break
 *   (Whitespace-Run) positioniert, damit keine teuren Textmetriken nötig sind.
 * - Sonderzeichen werden nach Windows-1252 konvertiert (Helvetica/WinAnsi); nicht
 *   darstellbare Zeichen werden zu '?'.
 * - Ausgabe ist ein valides PDF (Header, Objekte, xref, trailer, %%EOF).
 */
final class PdfExportWriter {
    private const PAGE_WIDTH = 595;
    private const PAGE_HEIGHT = 842;
    private const MARGIN = 40;
    private const FONT_SIZE = 9;
    private const LINE_HEIGHT = 13;

    /** @var list<list<string>> */
    private array $pages = [];

    public function __construct(private string $title) {
    }

    /**
     * Fügt Textzeilen hinzu und paginiert automatisch (maxLines je Seite;
     * Fortsetzungsseiten erhalten einen eigenen Titel).
     *
     * @param list<string> $lines
     */
    public function addLines(array $lines): void {
        $first = true;
        foreach (array_chunk(array_values($lines), $this->maxLinesPerPage()) as $chunk) {
            $pageTitle = $first ? $this->title : $this->title . ' (Fortsetzung)';
            $this->pages[] = array_merge([$pageTitle], $chunk);
            $first = false;
        }
    }

    private function maxLinesPerPage(): int {
        return (int)floor((self::PAGE_HEIGHT - 2 * self::MARGIN) / self::LINE_HEIGHT);
    }

    public function build(): string {
        if ($this->pages === []) {
            $this->pages[] = [$this->title];
        }

        $objects = [];
        // 1: Catalog, 2: Pages, 3: Font; je Seite: Page-Objekt + Content-Objekt
        $pageObjectIds = [];
        $nextId = 4;
        foreach ($this->pages as $lines) {
            $pageObjectIds[] = $nextId;
            $nextId += 2;
        }
        $pagesId = 2;
        $kids = implode(' ', array_map(static fn(int $id): string => $id . ' 0 R', $pageObjectIds));
        $objects[1] = '<< /Type /Catalog /Pages ' . $pagesId . ' 0 R >>';
        $objects[$pagesId] = '<< /Type /Pages /Count ' . count($pageObjectIds) . ' /Kids [' . $kids . '] >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';

        foreach ($this->pages as $index => $lines) {
            $pageId = $pageObjectIds[$index];
            $contentId = $pageId + 1;
            $objects[$pageId] = '<< /Type /Page /Parent ' . $pagesId . ' 0 R /MediaBox [0 0 ' . self::PAGE_WIDTH . ' ' . self::PAGE_HEIGHT . '] /Resources << /Font << /F1 3 0 R >> >> /Contents ' . $contentId . ' 0 R >>';
            $objects[$contentId] = $this->contentStream($lines);
        }

        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xrefPos = strlen($pdf);
        $maxId = max(array_keys($objects));
        $pdf .= "xref\n0 " . ($maxId + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($id = 1; $id <= $maxId; $id++) {
            $pdf .= sprintf('%010d 00000 n ', $offsets[$id] ?? 0) . "\n";
        }
        $pdf .= 'trailer' . "\n" . '<< /Size ' . ($maxId + 1) . ' /Root 1 0 R >>' . "\n";
        $pdf .= "startxref\n" . $xrefPos . "\n%%EOF\n";

        return $pdf;
    }

    /** @param list<string> $lines */
    private function contentStream(array $lines): string {
        $lines = array_slice($lines, 0, $this->maxLinesPerPage());

        $ops = [];
        $ops[] = 'BT';
        $ops[] = '/F1 ' . self::FONT_SIZE . ' Tf';
        $ops[] = self::LINE_HEIGHT . ' TL';
        $y = self::PAGE_HEIGHT - self::MARGIN;
        foreach ($lines as $line) {
            $ops[] = '1 0 0 1 ' . self::MARGIN . ' ' . $y . ' Tm';
            $ops[] = '(' . $this->escape($line) . ') Tj';
            $y -= self::LINE_HEIGHT;
        }
        $ops[] = 'ET';
        $stream = implode("\n", $ops) . "\n";

        return '<< /Length ' . strlen($stream) . ' >>' . "\nstream\n" . $stream . 'endstream';
    }

    private function escape(string $text): string {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $this->toWinAnsi($text));
    }

    private function toWinAnsi(string $text): string {
        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
        }
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        if ($converted === false) {
            $converted = @iconv('UTF-8', 'Windows-1252//IGNORE', $text);
        }

        return $converted === false ? (string)preg_replace('/[^\x00-\x7F]/', '?', $text) : $converted;
    }
}
