<?php

declare(strict_types=1);

namespace Standards\Sniffs\Whitespaces;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

final class LineWhitespaceSniff implements Sniff
{
    #[Override]
    public function process(File $phpcsFile, mixed $stackPtr): int
    {
        $allowedBlankLines = 1;
        $atLineStart = true;
        $eol = $phpcsFile->eolChar;

        foreach ($phpcsFile->getTokens() as $key => $token) {
            $content = $token['orig_content'] ?? $token['content'];

            if ($token['code'] !== T_WHITESPACE) {
                $allowedBlankLines = $token['code'] === T_OPEN_CURLY_BRACKET ? 0 : 1;
                $atLineStart = $this->endsLine($content);

                continue;
            }

            if ($content === $eol && (!$atLineStart || $allowedBlankLines > 0)) {
                if ($atLineStart) {
                    $allowedBlankLines--;
                }

                $atLineStart = true;

                continue;
            }

            if (strpbrk($content, characters: "\r\n") === false) {
                continue;
            }

            $lines = preg_split(pattern: '/(?<=\n)|(?<=\r)(?!\n)/', subject: $content, flags: PREG_SPLIT_NO_EMPTY);
            $indent = $this->endsLine($content) ? '' : array_pop($lines);
            $fixed = '';

            foreach ($lines as $line) {
                $fix = false;

                if ($atLineStart && $allowedBlankLines-- <= 0) {
                    $fix = $phpcsFile->addFixableError(
                        error: 'Extra empty line must be removed',
                        stackPtr: $key,
                        code: 'LineWhitespace',
                    );
                }

                if (!$fix) {
                    $fixed .= $line;
                }

                $atLineStart = true;
            }

            $fixed .= $indent;

            if ($fixed !== $content) {
                $phpcsFile->fixer->replaceToken($key, $fixed);
            }
        }

        return $phpcsFile->numTokens;
    }

    #[Override]
    public function register(): array
    {
        return [T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO];
    }

    private function endsLine(string $content): bool
    {
        $last = $content[-1] ?? '';

        return $last === "\n" || $last === "\r";
    }
}
