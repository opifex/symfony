<?php

declare(strict_types=1);

namespace Standards\Sniffs\Operators;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

final class OperatorIncDecSniff implements Sniff
{
    private const array OPERAND_START_TOKENS = Tokens::NAME_TOKENS + [
        T_VARIABLE => T_VARIABLE,
        T_DOLLAR => T_DOLLAR,
        T_SELF => T_SELF,
        T_PARENT => T_PARENT,
        T_STATIC => T_STATIC,
        T_OPEN_PARENTHESIS => T_OPEN_PARENTHESIS,
        T_OPEN_SHORT_ARRAY => T_OPEN_SHORT_ARRAY,
        T_ARRAY => T_ARRAY,
        T_CONSTANT_ENCAPSED_STRING => T_CONSTANT_ENCAPSED_STRING,
        T_DOUBLE_QUOTED_STRING => T_DOUBLE_QUOTED_STRING,
        T_BINARY_CAST => T_BINARY_CAST,
    ];

    #[Override]
    public function process(File $phpcsFile, mixed $stackPtr): void
    {
        $next = $phpcsFile->findNext(types: Tokens::EMPTY_TOKENS, start: $stackPtr + 1, exclude: true);
        $nextCode = $phpcsFile->getTokens()[$next]['code'] ?? null;

        if ($nextCode !== null && isset(self::OPERAND_START_TOKENS[$nextCode])) {
            $phpcsFile->addError(
                error: 'Increment and decrement operators must have postfix format.',
                stackPtr: $stackPtr,
                code: 'OperatorIncDec',
            );
        }
    }

    #[Override]
    public function register(): array
    {
        return [T_DEC, T_INC];
    }
}
