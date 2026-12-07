<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_fredkicommander;

use moodle_exception;

/**
 * Reads the text of an uploaded document (PDF, Word, LibreOffice, PowerPoint or plain text).
 *
 * The text is only used for the current chat (e.g. to write quiz questions); the file itself is not kept.
 *
 * @package    local_fredkicommander
 * @copyright  2026 LERNSTEINE® Ralf Hagemeister
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class document {
    /** Largest accepted file in bytes. */
    const MAXBYTES = 20 * 1024 * 1024;
    /** Most characters of a document that are kept (about 100 pages). */
    const MAXCHARS = 250000;
    /** Default number of characters handed to FredKI® per instruction. */
    const BUDGET = 12000;
    /** Size of the parts a long document is divided into. */
    const CHUNK = 1500;
    /** Accepted file extensions. */
    const EXTENSIONS = ['pdf', 'docx', 'odt', 'pptx', 'odp', 'txt', 'md', 'html', 'htm'];

    /**
     * Extracts the plain text of a file.
     *
     * @param string $path path of the uploaded file
     * @param string $filename original name (for the file type)
     * @return string text, whitespace normalised
     */
    public static function extract(string $path, string $filename): string {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($extension, self::EXTENSIONS, true)) {
            throw new moodle_exception(
                'documenttype',
                'local_fredkicommander',
                '',
                implode(', ', array_merge(self::EXTENSIONS, images::EXTENSIONS))
            );
        }
        if (!is_readable($path) || filesize($path) > self::MAXBYTES) {
            throw new moodle_exception('documenttoolarge', 'local_fredkicommander', '', display_size(self::MAXBYTES));
        }
        switch ($extension) {
            case 'pdf':
                $text = self::pdf($path);
                break;
            case 'docx':
                $text = self::zipxml($path, ['~^word/document\.xml$~'], ['w:p', 'w:br', 'w:tab']);
                break;
            case 'pptx':
                $text = self::zipxml($path, ['~^ppt/slides/slide\d+\.xml$~'], ['a:p', 'a:br']);
                break;
            case 'odt':
            case 'odp':
                $text = self::zipxml($path, ['~^content\.xml$~'], ['text:p', 'text:h', 'text:line-break', 'text:tab']);
                break;
            case 'html':
            case 'htm':
                $text = html_to_text((string)file_get_contents($path), 0, false);
                break;
            default:
                $text = (string)file_get_contents($path);
        }
        $text = self::normalise($text);
        if (!self::readable($text)) {
            throw new moodle_exception('documentempty', 'local_fredkicommander');
        }
        return $text;
    }

    /**
     * Shortens the text to the size that is kept.
     *
     * @param string $text
     * @return array [text, whether it was shortened]
     */
    public static function limit(string $text): array {
        if (\core_text::strlen($text) <= self::MAXCHARS) {
            return [$text, false];
        }
        return [\core_text::substr($text, 0, self::MAXCHARS), true];
    }

    /**
     * The parts of a long document that fit an instruction best, within a character budget.
     *
     * Parts that share words with the instruction come first (e.g. "questions about the method"). Without such words
     * (e.g. "create a test") the parts are spread evenly over the whole document. The order of the document is kept.
     *
     * @param string $text whole text
     * @param string[] $words words of the instruction (lower case)
     * @param int $budget maximum characters
     * @return string
     */
    public static function excerpt(string $text, array $words, int $budget): string {
        if (\core_text::strlen($text) <= $budget) {
            return $text;
        }
        $chunks = self::chunks($text);
        $count = count($chunks);
        $scores = [];
        foreach ($chunks as $i => $chunk) {
            $lower = \core_text::strtolower($chunk);
            $score = 0;
            foreach ($words as $word) {
                $score += substr_count($lower, $word);
            }
            $scores[$i] = $score;
        }
        $order = [];
        if (max($scores) > 0) {
            arsort($scores);
            $order = array_keys(array_filter($scores, fn($s) => $s > 0));
        }
        // Fill up (or start) with parts spread evenly over the document.
        $average = max(1, (int)(\core_text::strlen($text) / $count));
        $slots = max(1, (int)floor($budget / $average));
        for ($k = 0; $k < $slots; $k++) {
            $order[] = (int)floor($k * $count / $slots);
        }
        $chosen = [];
        $used = 0;
        foreach (array_unique($order) as $i) {
            $length = \core_text::strlen($chunks[$i]) + 30;
            if ($used + $length > $budget) {
                continue;
            }
            $chosen[] = $i;
            $used += $length;
        }
        sort($chosen);
        $parts = [];
        foreach ($chosen as $i) {
            $parts[] = '[Part ' . ($i + 1) . ' of ' . $count . "]\n" . $chunks[$i];
        }
        return implode("\n[...]\n", $parts);
    }

    /**
     * One of several slices of a document (e.g. for the 2nd of 4 batches of quiz questions), so that every batch
     * works on a different part. Within the slice, parts that fit the words come first.
     *
     * @param string $text whole text
     * @param string[] $words words of the topic (lower case), may be empty
     * @param int $budget maximum characters
     * @param int $slice number of the slice, from 0
     * @param int $slices number of slices
     * @return string
     */
    public static function slice(string $text, array $words, int $budget, int $slice, int $slices): string {
        $chunks = self::chunks($text);
        $count = count($chunks);
        $slices = max(1, $slices);
        if ($words) {
            // With a topic: the matching parts of the whole document, a different group for every batch.
            $scores = [];
            foreach ($chunks as $i => $chunk) {
                $lower = \core_text::strtolower($chunk);
                $scores[$i] = 0;
                foreach ($words as $word) {
                    $scores[$i] += substr_count($lower, $word);
                }
            }
            arsort($scores);
            $matching = array_keys(array_filter($scores, fn($s) => $s > 0));
            if ($matching) {
                $per = max(1, (int)ceil(count($matching) / $slices));
                $group = array_slice($matching, ($slice % $slices) * $per, $per) ?: $matching;
                sort($group);
                return self::join($chunks, $group, $budget);
            }
        }
        $from = (int)floor(($slice % $slices) * $count / $slices);
        $to = max($from + 1, (int)floor((($slice % $slices) + 1) * $count / $slices));
        return self::excerpt(implode("\n\n", array_slice($chunks, $from, $to - $from)), [], $budget);
    }

    /**
     * Joins chosen parts within a budget.
     *
     * @param string[] $chunks
     * @param int[] $chosen
     * @param int $budget
     * @return string
     */
    protected static function join(array $chunks, array $chosen, int $budget): string {
        $parts = [];
        $used = 0;
        foreach ($chosen as $i) {
            $length = \core_text::strlen($chunks[$i]) + 30;
            if ($used + $length > $budget && $parts) {
                break;
            }
            $parts[] = $chunks[$i];
            $used += $length;
        }
        return implode("\n[...]\n", $parts);
    }

    /**
     * Divides a text into parts of about CHUNK characters along paragraphs.
     *
     * @param string $text
     * @return string[]
     */
    protected static function chunks(string $text): array {
        $chunks = [];
        $current = '';
        foreach (preg_split('~\n\s*\n|\n(?=\S)~u', $text) as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph === '') {
                continue;
            }
            while (\core_text::strlen($paragraph) > self::CHUNK) {
                if ($current !== '') {
                    $chunks[] = $current;
                    $current = '';
                }
                $chunks[] = \core_text::substr($paragraph, 0, self::CHUNK);
                $paragraph = \core_text::substr($paragraph, self::CHUNK);
            }
            if ($current !== '' && \core_text::strlen($current) + \core_text::strlen($paragraph) > self::CHUNK) {
                $chunks[] = $current;
                $current = '';
            }
            $current .= ($current === '' ? '' : "\n") . $paragraph;
        }
        if ($current !== '') {
            $chunks[] = $current;
        }
        return $chunks ?: [$text];
    }

    /**
     * Text of XML files inside a ZIP based office document.
     *
     * @param string $path
     * @param string[] $patterns names of the XML files (regular expressions)
     * @param string[] $breaks elements that end a line
     * @return string
     */
    protected static function zipxml(string $path, array $patterns, array $breaks): string {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new moodle_exception('documentempty', 'local_fredkicommander');
        }
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $name)) {
                    $names[] = $name;
                }
            }
        }
        natsort($names);
        $text = '';
        foreach ($names as $name) {
            $xml = (string)$zip->getFromName($name);
            foreach ($breaks as $element) {
                $xml = preg_replace('~</' . preg_quote($element, '~') . '>|<' . preg_quote($element, '~') . '\s*/>~', "$0\n", $xml);
            }
            $text .= html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8') . "\n\n";
        }
        $zip->close();
        return $text;
    }

    /**
     * Text of a PDF: with pdftotext (poppler) if available, otherwise with a simple reader of its own.
     *
     * @param string $path
     * @return string
     */
    protected static function pdf(string $path): string {
        $binary = trim((string)get_config('local_fredkicommander', 'pathtopdftotext'));
        if ($binary !== '' && is_executable($binary) && function_exists('exec')) {
            $out = make_request_directory() . '/text.txt';
            $command = escapeshellarg($binary) . ' -enc UTF-8 -layout ' . escapeshellarg($path) . ' ' . escapeshellarg($out);
            $lines = [];
            $status = 1;
            exec($command . ' 2>&1', $lines, $status);
            if ($status === 0 && is_readable($out)) {
                $text = (string)file_get_contents($out);
                if (self::readable(self::normalise($text))) {
                    return $text;
                }
            }
        }
        return self::pdf_parser($path);
    }

    /**
     * Text of a PDF read with the bundled PdfParser library.
     *
     * @param string $path
     * @return string
     */
    protected static function pdf_parser(string $path): string {
        self::autoload();
        try {
            $config = new \Smalot\PdfParser\Config();
            $config->setRetainImageContent(false);
            $config->setDecodeMemoryLimit(64 * 1024 * 1024);
            $parser = new \Smalot\PdfParser\Parser([], $config);
            return $parser->parseFile($path)->getText();
        } catch (\Throwable $e) {
            debugging('PDF could not be read: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return '';
        }
    }

    /**
     * Registers the class loader of the bundled PdfParser library.
     */
    protected static function autoload(): void {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $base = __DIR__ . '/../lib/pdfparser/';
        spl_autoload_register(function ($class) use ($base) {
            if (strpos($class, 'Smalot\\PdfParser\\') !== 0) {
                return;
            }
            $file = $base . str_replace('\\', '/', $class) . '.php';
            if (is_readable($file)) {
                require_once($file);
            }
        });
    }

    /**
     * Normalises whitespace.
     *
     * @param string $text
     * @return string
     */
    protected static function normalise(string $text): string {
        $text = \core_text::convert($text, 'UTF-8', 'UTF-8');
        $text = preg_replace('~[^\P{C}\n\t]~u', ' ', $text);
        $text = preg_replace('~[ \t\x{00A0}]+~u', ' ', $text);
        $text = preg_replace('~ *\n *~', "\n", $text);
        $text = preg_replace('~\n{3,}~', "\n\n", $text);
        return trim((string)$text);
    }

    /**
     * Whether the text looks like readable language (and not like encoded font data).
     *
     * @param string $text
     * @return bool
     */
    public static function readable(string $text): bool {
        $length = \core_text::strlen($text);
        if ($length < 40) {
            return false;
        }
        $letters = preg_match_all('~[\p{L}\s]~u', $text);
        $words = preg_match_all('~\b\p{L}{3,}\b~u', $text);
        return $letters / $length > 0.7 && $words >= 8;
    }
}
