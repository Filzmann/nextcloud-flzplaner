<?php

declare(strict_types=1);

use OCA\FlzPlaner\Service\PdfExportWriter;

require_once __DIR__ . '/../bootstrap.php';

$fail = static function (string $message): void { throw new RuntimeException($message); };

// 1) Grundgerüst: Header, xref, trailer, %%EOF.
$writer = new PdfExportWriter('Test titel');
$writer->addLines(['Zeile eins', 'Zeile zwei']);
$pdf = $writer->build();
if (!str_starts_with($pdf, "%PDF-1.4\n")) $fail('PDF-Header fehlt.');
if (!str_ends_with($pdf, "%%EOF\n")) $fail('%%EOF fehlt.');
if (!str_contains($pdf, "xref\n") || !str_contains($pdf, 'startxref') || !str_contains($pdf, '/Type /Catalog')) $fail('xref/trailer/Catalog fehlen.');
if (!str_contains($pdf, '/Count 1')) $fail('Eine Seite erwartet (/Count 1).');

// 2) Escaping von Klammern/Backslash und WinAnsi-Konvertierung (ä = 0xE4 in cp1252).
$writer = new PdfExportWriter('Sonderzeichen (Test) \\ mit Umlaut äöüß');
$writer->addLines(['Spalte (mit) \\ Klammern']);
$pdf = $writer->build();
$win = iconv('UTF-8', 'Windows-1252', 'Sonderzeichen (Test) \\ mit Umlaut äöüß');
if (!str_contains($pdf, '(' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $win) . ')')) $fail('Titel muss escaped und cp1252-kodiert im Stream stehen.');
if (str_contains($pdf, "\xC3\xA4")) $fail('UTF-8-ä darf nicht roh im PDF stehen (WinAnsi erwartet).');

// 3) Paginierung: 200 Zeilen -> mehrere Seiten, jede mit Titel bzw. Fortsetzung.
$writer = new PdfExportWriter('Liste');
$lines = [];
for ($i = 1; $i <= 200; $i++) $lines[] = 'Zeile ' . $i;
$writer->addLines($lines);
$pdf = $writer->build();
if (!str_contains($pdf, '/Count 4')) $fail('200 Zeilen müssen auf 4 Seiten paginieren (/Count 4), got: ' . (preg_match('/\/Count (\d+)/', $pdf, $m) ? $m[1] : '?'));
if (!str_contains($pdf, 'Fortsetzung')) $fail('Fortsetzungsseiten müssen als solche gekennzeichnet sein.');

// 4) Leere Eingabe liefert trotzdem ein valides einseitiges PDF.
$writer = new PdfExportWriter('Leer');
$pdf = $writer->build();
if (!str_starts_with($pdf, '%PDF-') || !str_contains($pdf, '/Count 1')) $fail('Leeres PDF muss valide und einseitig sein.');

echo 'FlzPlaner PdfExportWriter tests passed' . PHP_EOL;
