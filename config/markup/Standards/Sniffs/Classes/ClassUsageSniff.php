<?php

declare(strict_types=1);

namespace Standards\Sniffs\Classes;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

final class ClassUsageSniff implements Sniff
{
    #[Override]
    public function process(File $phpcsFile, mixed $stackPtr): void
    {
        $tokens = $phpcsFile->getTokens();
        $currentToken = $tokens[$stackPtr];
        $statementStart = $phpcsFile->findPrevious(
            types: [T_USE, T_SEMICOLON, T_OPEN_CURLY_BRACKET, T_CLOSE_CURLY_BRACKET, T_OPEN_TAG, T_CLOSE_TAG],
            start: $stackPtr - 1,
        );

        if (
            $statementStart !== false
            && $tokens[$statementStart]['code'] === T_USE
            && !isset($tokens[$statementStart]['parenthesis_owner'])
            && !$phpcsFile->hasCondition($statementStart, types: Tokens::OO_SCOPE_TOKENS)
        ) {
            return;
        }

        $phpcsFile->addError(
            error: 'Missing import for "%s" via use statement',
            stackPtr: $stackPtr,
            code: 'ClassUsage',
            data: [$currentToken['content']],
        );
    }

    #[Override]
    public function register(): array
    {
        return [T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE];
    }
}
