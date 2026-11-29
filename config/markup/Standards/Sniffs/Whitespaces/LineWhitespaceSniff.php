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
        $eol = $phpcsFile->eolChar;

        foreach ($phpcsFile->getTokens() as $key => $token) {
            if ($token['code'] !== T_WHITESPACE) {
                $allowedBlankLines = $token['code'] === T_OPEN_CURLY_BRACKET ? 0 : 1;

                continue;
            }

            if ($token['column'] !== 1 || !str_ends_with($token['content'], $eol)) {
                continue;
            }

            if ($allowedBlankLines > 0) {
                $allowedBlankLines--;

                continue;
            }

            $fix = $phpcsFile->addFixableError(
                error: 'Extra empty line must be removed',
                stackPtr: $key,
                code: 'LineWhitespace',
            );

            if ($fix) {
                $phpcsFile->fixer->replaceToken($key, content: '');
            }
        }

        return $phpcsFile->numTokens;
    }

    #[Override]
    public function register(): array
    {
        return [T_OPEN_TAG];
    }
}
