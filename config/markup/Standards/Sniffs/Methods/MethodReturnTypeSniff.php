<?php

declare(strict_types=1);

namespace Standards\Sniffs\Methods;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

final class MethodReturnTypeSniff implements Sniff
{
    private const array MAGIC_METHODS = [
        '__construct',
        '__destruct',
        '__call',
        '__callstatic',
        '__get',
        '__set',
        '__isset',
        '__unset',
        '__serialize',
        '__unserialize',
        '__sleep',
        '__wakeup',
        '__tostring',
        '__invoke',
        '__set_state',
        '__clone',
        '__debuginfo',
    ];

    #[Override]
    public function process(File $phpcsFile, mixed $stackPtr): void
    {
        $methodProperties = $phpcsFile->getMethodProperties($stackPtr);

        if ((string) $methodProperties['return_type'] !== '') {
            return;
        }

        $methodName = $this->getMethodName($phpcsFile, $stackPtr);

        if ($this->isMagicMethod($phpcsFile, $stackPtr, $methodName) && !$this->hasReturnValue($phpcsFile, $stackPtr)) {
            return;
        }

        $phpcsFile->addError(
            error: 'Return type for the method "%s" is not specified',
            stackPtr: $stackPtr,
            code: 'MethodReturnType',
            data: [$methodName],
        );
    }

    #[Override]
    public function register(): array
    {
        return [T_FUNCTION, T_FN, T_CLOSURE];
    }

    private function isMagicMethod(File $phpcsFile, int $stackPtr, string $methodName): bool
    {
        $conditions = $phpcsFile->getTokens()[$stackPtr]['conditions'];
        $scopeKey = array_key_last($conditions);

        return $scopeKey !== null
            && isset(Tokens::OO_SCOPE_TOKENS[$conditions[$scopeKey]])
            && in_array(needle: strtolower($methodName), haystack: self::MAGIC_METHODS, strict: true);
    }

    private function hasReturnValue(File $phpcsFile, int $stackPtr): bool
    {
        $tokens = $phpcsFile->getTokens();

        if (!isset($tokens[$stackPtr]['scope_opener'], $tokens[$stackPtr]['scope_closer'])) {
            return false;
        }

        $tokenPtr = $tokens[$stackPtr]['scope_opener'];
        $closer = $tokens[$stackPtr]['scope_closer'];
        $types = [T_RETURN, T_YIELD, T_YIELD_FROM, T_FN];

        while ($tokenPtr = $phpcsFile->findNext($types, start: $tokenPtr + 1, end: $closer)) {
            if ($tokens[$tokenPtr]['code'] === T_FN) {
                // PHPCS omits arrow functions from the conditions of their expression tokens.
                $tokenPtr = $tokens[$tokenPtr]['scope_closer'] ?? $tokenPtr;

                continue;
            }

            $functionScopes = array_intersect($tokens[$tokenPtr]['conditions'], [T_FUNCTION, T_CLOSURE]);

            if (array_key_last($functionScopes) !== $stackPtr) {
                continue;
            }

            if ($tokens[$tokenPtr]['code'] !== T_RETURN) {
                return true;
            }

            $next = $phpcsFile->findNext(types: Tokens::EMPTY_TOKENS, start: $tokenPtr + 1, exclude: true);

            if (!in_array($tokens[$next]['code'], haystack: [T_SEMICOLON, T_CLOSE_TAG], strict: true)) {
                return true;
            }
        }

        return false;
    }

    private function getMethodName(File $phpcsFile, mixed $stackPtr): string
    {
        return match ($phpcsFile->getTokens()[$stackPtr]['code']) {
            T_FN => 'arrow function',
            T_CLOSURE => 'closure',
            default => $phpcsFile->getDeclarationName($stackPtr) ?? 'closure',
        };
    }
}
