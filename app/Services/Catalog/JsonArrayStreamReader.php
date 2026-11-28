<?php

namespace App\Services\Catalog;

use Generator;
use JsonException;
use RuntimeException;

class JsonArrayStreamReader
{
    /**
     * Stream top-level elements from a JSON file whose root value is a JSON array.
     * Uses C-level strcspn() scanning to avoid per-byte PHP string concatenation overhead.
     *
     * @return Generator<int, array<string, mixed>>
     *
     * @throws RuntimeException|JsonException
     */
    public function stream(string $path, int $limit = 0, int $bufferSize = 65536): Generator
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Unable to open JSON file for streaming: {$path}");
        }

        try {
            $started = false;
            $closed = false;
            $expectingElementOrEnd = false;
            $expectingCommaOrEnd = false;
            $trailingComma = false;

            $depth = 0;
            $inString = false;
            $escaped = false;
            $elementBuffer = '';
            $yielded = 0;
            $firstChunk = true;

            while (! feof($handle)) {
                $chunk = fread($handle, $bufferSize);
                if ($chunk === false) {
                    throw new RuntimeException("Error reading JSON stream from: {$path}");
                }
                if ($chunk === '') {
                    continue;
                }

                // Strip UTF-8 BOM if present at the very beginning
                if ($firstChunk) {
                    $firstChunk = false;
                    if (str_starts_with($chunk, "\xEF\xBB\xBF")) {
                        $chunk = substr($chunk, 3);
                    }
                }

                $len = strlen($chunk);
                $i = 0;

                while ($i < $len) {
                    if ($depth >= 2) {
                        if ($inString) {
                            if ($escaped) {
                                $elementBuffer .= $chunk[$i];
                                $escaped = false;
                                $i++;

                                continue;
                            }

                            $skip = strcspn($chunk, '"\\', $i);
                            if ($i + $skip >= $len) {
                                $elementBuffer .= substr($chunk, $i);
                                break;
                            }

                            $elementBuffer .= substr($chunk, $i, $skip + 1);
                            $i += $skip;
                            $ch = $chunk[$i];
                            $i++;

                            if ($ch === '\\') {
                                if ($i < $len) {
                                    $elementBuffer .= $chunk[$i];
                                    $i++;
                                } else {
                                    $escaped = true;
                                }
                            } else {
                                $inString = false;
                            }

                            continue;
                        }

                        $skip = strcspn($chunk, '"{}[]', $i);
                        if ($i + $skip >= $len) {
                            $elementBuffer .= substr($chunk, $i);
                            break;
                        }

                        $elementBuffer .= substr($chunk, $i, $skip + 1);
                        $i += $skip;
                        $ch = $chunk[$i];
                        $i++;

                        if ($ch === '"') {
                            $inString = true;
                        } elseif ($ch === '{' || $ch === '[') {
                            $depth++;
                        } else {
                            $depth--;
                            if ($depth === 1) {
                                $decoded = json_decode($elementBuffer, true, 512, JSON_THROW_ON_ERROR);
                                $elementBuffer = '';
                                if (! is_array($decoded)) {
                                    throw new RuntimeException("Invalid JSON element in {$path}: expected object.");
                                }

                                yield $decoded;
                                $yielded++;

                                if ($limit > 0 && $yielded >= $limit) {
                                    return;
                                }

                                $expectingCommaOrEnd = true;
                                $expectingElementOrEnd = false;
                                $trailingComma = false;
                            }
                        }

                        continue;
                    }

                    $ch = $chunk[$i];
                    $i++;

                    if (! $started) {
                        if ($this->isWhitespace($ch)) {
                            continue;
                        }
                        if ($ch !== '[') {
                            throw new RuntimeException("Invalid JSON array in {$path}: expected '['.");
                        }
                        $started = true;
                        $depth = 1;
                        $expectingElementOrEnd = true;

                        continue;
                    }

                    if ($closed) {
                        if (! $this->isWhitespace($ch)) {
                            throw new RuntimeException("Invalid trailing content after JSON array in {$path}.");
                        }

                        continue;
                    }

                    // At root array level (depth === 1)
                    if ($this->isWhitespace($ch)) {
                        continue;
                    }

                    if ($expectingElementOrEnd) {
                        if ($ch === ']') {
                            if ($trailingComma) {
                                throw new RuntimeException("Malformed JSON array in {$path}: trailing comma before ']'.");
                            }
                            $closed = true;
                            $depth = 0;

                            continue;
                        }

                        if ($ch === '{') {
                            $depth = 2;
                            $elementBuffer = '{';
                            $inString = false;
                            $escaped = false;
                            $expectingElementOrEnd = false;
                            $trailingComma = false;

                            continue;
                        }

                        throw new RuntimeException("Malformed JSON array in {$path}: unexpected character '{$ch}'.");
                    }

                    if ($expectingCommaOrEnd) {
                        if ($ch === ',') {
                            $expectingCommaOrEnd = false;
                            $expectingElementOrEnd = true;
                            $trailingComma = true;

                            continue;
                        }

                        if ($ch === ']') {
                            $closed = true;
                            $depth = 0;

                            continue;
                        }

                        throw new RuntimeException("Malformed JSON array in {$path}: expected ',' or ']', got '{$ch}'.");
                    }
                }
            }

            if (! $started || ! $closed || $depth !== 0 || $inString) {
                throw new RuntimeException("Malformed or truncated JSON array in {$path}: unexpected end of file.");
            }
        } finally {
            fclose($handle);
        }
    }

    protected function isWhitespace(string $ch): bool
    {
        return $ch === ' ' || $ch === "\n" || $ch === "\r" || $ch === "\t";
    }
}
