<?php

declare(strict_types=1);

namespace Standards\Sniffs\Whitespaces;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

final class CodeWhitespaceSniff implements Sniff
{
    private const array OPEN_TOKENS = [
        T_ATTRIBUTE,
        T_BOOLEAN_NOT,
        T_OPEN_CURLY_BRACKET,
        T_OPEN_PARENTHESIS,
        T_OPEN_SHORT_ARRAY,
        T_OPEN_SQUARE_BRACKET,
    ];

    private const array CLOSE_TOKENS = [
        T_ATTRIBUTE_END,
        T_CLOSE_CURLY_BRACKET,
        T_CLOSE_PARENTHESIS,
        T_CLOSE_SHORT_ARRAY,
        T_CLOSE_SQUARE_BRACKET,
        T_SEMICOLON,
    ];

    #[Override]
    public function process(File $phpcsFile, mixed $stackPtr): void
    {
        $tokens = $phpcsFile->getTokens();
        $currentToken = $tokens[$stackPtr];
        $previousCode = $tokens[$stackPtr - 1]['code'] ?? null;
        $previousContent = $tokens[$stackPtr - 1]['content'] ?? '';
        $nextCode = $tokens[$stackPtr + 1]['code'] ?? null;

        if (
            $currentToken['column'] === 1
            || strpbrk($currentToken['content'], characters: "\r\n") !== false
            || $nextCode === null
            || $previousCode === T_COMMENT
            || str_ends_with($previousContent, needle: "\n")
            || str_ends_with($previousContent, needle: "\r")
        ) {
            return;
        }

        $spaceInBegin = in_array($previousCode, haystack: self::OPEN_TOKENS, strict: true);
        $spaceInEnd = in_array($nextCode, haystack: self::CLOSE_TOKENS, strict: true);
        $expectedWhitespace = $spaceInBegin || $spaceInEnd ? '' : ' ';

        if (
            ($currentToken['orig_content'] ?? $currentToken['content']) !== $expectedWhitespace
            && $phpcsFile->addFixableError(
                error: 'Extra whitespaces must be removed',
                stackPtr: $stackPtr,
                code: 'CodeWhitespace',
            )
        ) {
            $phpcsFile->fixer->replaceToken($stackPtr, $expectedWhitespace);
        }
    }

    #[Override]
    public function register(): array
    {
        return [T_WHITESPACE];
    }
}
