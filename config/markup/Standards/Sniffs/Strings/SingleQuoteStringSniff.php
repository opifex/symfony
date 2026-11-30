<?php

declare(strict_types=1);

namespace Standards\Sniffs\Strings;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

final class SingleQuoteStringSniff implements Sniff
{
    #[Override]
    public function process(File $phpcsFile, mixed $stackPtr): void
    {
        $token = $phpcsFile->getTokens()[$stackPtr];
        $constantContent = $token['orig_content'] ?? $token['content'];
        $prefixLength = strspn($constantContent, characters: 'bB', length: 1);
        $quotedContent = substr($constantContent, $prefixLength);

        if (
            strlen($quotedContent) < 2
            || !str_starts_with($quotedContent, needle: '"')
            || !str_ends_with($quotedContent, needle: '"')
            || strpbrk($quotedContent, characters: '$\\') !== false
        ) {
            return;
        }

        $fix = $phpcsFile->addFixableError(
            error: 'String must be enclosed in single quotes',
            stackPtr: $stackPtr,
            code: 'ConstantString',
        );

        if ($fix) {
            $prefix = substr($constantContent, offset: 0, length: $prefixLength);
            $literal = substr($quotedContent, offset: 1, length: -1);
            $content = str_replace(search: '\'', replace: '\\\'', subject: $literal);
            $phpcsFile->fixer->replaceToken($stackPtr, content: $prefix . '\'' . $content . '\'');
        }
    }

    #[Override]
    public function register(): array
    {
        return [T_CONSTANT_ENCAPSED_STRING];
    }
}
