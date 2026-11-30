<?php

declare(strict_types=1);

namespace Standards\Sniffs\Whitespaces;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

final class CodeWhitespaceSniff implements Sniff
{
    private const array OPEN_TOKENS = [
        T_ATTRIBUTE => true,
        T_BOOLEAN_NOT => true,
        T_OPEN_CURLY_BRACKET => true,
        T_OPEN_PARENTHESIS => true,
        T_OPEN_SHORT_ARRAY => true,
        T_OPEN_SQUARE_BRACKET => true,
    ];

    private const array CLOSE_TOKENS = [
        T_ATTRIBUTE_END => true,
        T_CLOSE_CURLY_BRACKET => true,
        T_CLOSE_PARENTHESIS => true,
        T_CLOSE_SHORT_ARRAY => true,
        T_CLOSE_SQUARE_BRACKET => true,
        T_SEMICOLON => true,
    ];

    #[Override]
    public function process(File $phpcsFile, mixed $stackPtr): void
    {
        $tokens = $phpcsFile->getTokens();
        $currentToken = $tokens[$stackPtr];

        if ($currentToken['column'] === 1 || strpbrk($currentToken['content'], characters: "\r\n") !== false) {
            return;
        }

        $nextCode = $tokens[$stackPtr + 1]['code'] ?? null;
        $previousCode = $tokens[$stackPtr - 1]['code'] ?? '';
        $previousEnd = $tokens[$stackPtr - 1]['content'][-1] ?? '';

        if ($nextCode === null || $previousCode === T_COMMENT || $previousEnd === "\n" || $previousEnd === "\r") {
            return;
        }

        $removeWhitespace = isset(self::OPEN_TOKENS[$previousCode]) || isset(self::CLOSE_TOKENS[$nextCode]);
        $expectedWhitespace = $removeWhitespace ? '' : ' ';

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
