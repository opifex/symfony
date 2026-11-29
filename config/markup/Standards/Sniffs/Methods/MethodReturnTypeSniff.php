<?php

declare(strict_types=1);

namespace Standards\Sniffs\Methods;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

final class MethodReturnTypeSniff implements Sniff
{
    #[Override]
    public function process(File $phpcsFile, mixed $stackPtr): void
    {
        $methodProperties = $phpcsFile->getMethodProperties($stackPtr);

        if ((string) $methodProperties['return_type'] !== '') {
            return;
        }

        $methodName = $this->getMethodName($phpcsFile, $stackPtr);

        if (
            str_starts_with($methodName, needle: '__')
            && !$this->hasReturnValue($phpcsFile, $stackPtr)
        ) {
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

    private function hasReturnValue(File $phpcsFile, int $stackPtr): bool
    {
        $tokens = $phpcsFile->getTokens();

        if (!isset($tokens[$stackPtr]['scope_opener'], $tokens[$stackPtr]['scope_closer'])) {
            return false;
        }

        $returnPtr = $tokens[$stackPtr]['scope_opener'];
        $closer = $tokens[$stackPtr]['scope_closer'];

        while ($returnPtr = $phpcsFile->findNext(types: T_RETURN, start: $returnPtr + 1, end: $closer)) {
            $functionScopes = array_intersect($tokens[$returnPtr]['conditions'], [T_FUNCTION, T_CLOSURE]);

            if (array_key_last($functionScopes) !== $stackPtr) {
                continue;
            }

            $next = $phpcsFile->findNext(types: Tokens::EMPTY_TOKENS, start: $returnPtr + 1, exclude: true);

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
