<?php

declare(strict_types=1);

namespace Standards\Sniffs\Lists;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

final class TrailingCommaMultilineSniff implements Sniff
{
    private const array LIST_OWNERS = [T_FUNCTION, T_CLOSURE, T_FN, T_USE, T_ANON_CLASS, T_ARRAY, T_LIST];

    private const array CALLABLE_TOKENS = [
        ...Tokens::NAME_TOKENS,
        T_VARIABLE,
        T_SELF,
        T_PARENT,
        T_STATIC,
        T_CONSTANT_ENCAPSED_STRING,
        T_DOUBLE_QUOTED_STRING,
        T_CLOSE_SQUARE_BRACKET,
        T_CLOSE_SHORT_ARRAY,
    ];

    #[Override]
    public function process(File $phpcsFile, mixed $stackPtr): void
    {
        $tokens = $phpcsFile->getTokens();
        $currentToken = $tokens[$stackPtr];

        [$scopeOpener, $scopeCloser] = match ($currentToken['code']) {
            T_CLOSE_SHORT_ARRAY => [$currentToken['bracket_opener'], $currentToken['bracket_closer']],
            T_MATCH => [$currentToken['scope_opener'], $currentToken['scope_closer']],
            T_CLOSE_PARENTHESIS => [$currentToken['parenthesis_opener'], $currentToken['parenthesis_closer']],
        };

        if ($currentToken['code'] === T_CLOSE_PARENTHESIS) {
            $owner = $tokens[$scopeOpener]['parenthesis_owner'] ?? null;

            if (
                $owner !== null
                && !in_array($tokens[$owner]['code'], haystack: self::LIST_OWNERS, strict: true)
            ) {
                return;
            }

            if ($owner === null) {
                $previous = $phpcsFile->findPrevious(
                    types: Tokens::EMPTY_TOKENS,
                    start: $scopeOpener - 1,
                    exclude: true,
                );

                if ($previous === false || !$this->canEndCallable($phpcsFile, $tokens, $previous)) {
                    return;
                }
            }
        }

        $lastContent = $scopeCloser - 1;

        while ($lastContent > $scopeOpener && isset(Tokens::EMPTY_TOKENS[$tokens[$lastContent]['code']])) {
            $lastContent--;
        }

        if ($lastContent <= $scopeOpener) {
            return;
        }

        if (in_array($tokens[$lastContent]['code'], haystack: [T_COMMA, T_ELLIPSIS], strict: true)) {
            return;
        }

        if (
            $tokens[$lastContent]['line'] === $tokens[$scopeCloser]['line']
            && !$this->hasLineBreak($tokens, start: $lastContent + 1, end: $scopeCloser)
        ) {
            return;
        }

        $fix = $phpcsFile->addFixableError(
            error: 'Multi-line arrays, arguments and match expressions must have a trailing comma',
            stackPtr: $lastContent,
            code: 'TrailingCommaMultiline',
        );

        if ($fix === true) {
            $phpcsFile->fixer->addContent($lastContent, content: ',');
        }
    }

    #[Override]
    public function register(): array
    {
        return [T_CLOSE_SHORT_ARRAY, T_MATCH, T_CLOSE_PARENTHESIS];
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function hasLineBreak(array $tokens, int $start, int $end): bool
    {
        for ($ptr = $start; $ptr < $end; $ptr++) {
            if (strpbrk($tokens[$ptr]['content'], characters: "\r\n") !== false) {
                return true;
            }
        }

        return false;
    }

    /** @param array<int, array<string, mixed>> $tokens */
    private function canEndCallable(File $phpcsFile, array $tokens, int $pointer): bool
    {
        $token = $tokens[$pointer];

        if ($token['code'] === T_CLOSE_CURLY_BRACKET) {
            if (isset($token['scope_condition'])) {
                return $tokens[$token['scope_condition']]['code'] === T_ANON_CLASS;
            }

            $prefix = $phpcsFile->findPrevious(
                types: Tokens::EMPTY_TOKENS,
                start: $token['bracket_opener'] - 1,
                exclude: true,
            );

            return in_array(
                needle: $tokens[$prefix]['code'] ?? null,
                haystack: [T_DOLLAR, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON],
                strict: true,
            );
        }

        $owner = $token['parenthesis_owner'] ?? null;

        return match ($token['code']) {
            T_CLOSE_PARENTHESIS => $owner === null || !isset(Tokens::SCOPE_OPENERS[$tokens[$owner]['code']]),
            default => in_array($token['code'], haystack: self::CALLABLE_TOKENS, strict: true),
        };
    }
}
