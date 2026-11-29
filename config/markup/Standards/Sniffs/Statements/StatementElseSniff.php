<?php

declare(strict_types=1);

namespace Standards\Sniffs\Statements;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

final class StatementElseSniff implements Sniff
{
    #[Override]
    public function process(File $phpcsFile, mixed $stackPtr): void
    {
        $nextTokenPtr = $phpcsFile->findNext(types: Tokens::EMPTY_TOKENS, start: $stackPtr + 1, exclude: true);

        if (($phpcsFile->getTokens()[$nextTokenPtr]['code'] ?? null) !== T_IF) {
            $phpcsFile->addError(
                error: 'Usage of ELSE statement are basically not necessary',
                stackPtr: $stackPtr,
                code: 'StatementElse',
            );
        }
    }

    #[Override]
    public function register(): array
    {
        return [T_ELSE];
    }
}
