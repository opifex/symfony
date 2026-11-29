<?php

declare(strict_types=1);

namespace Standards\Sniffs\Lists;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

final class TrailingCommaMultilineSniff implements Sniff
{
    #[Override]
    public function process(File $phpcsFile, mixed $stackPtr): void
    {
        $tokens = $phpcsFile->getTokens();
        $currentToken = $tokens[$stackPtr];

        if ($currentToken['code'] === T_CLOSE_SHORT_ARRAY) {
            $scopeOpener = $currentToken['bracket_opener'];
            $scopeCloser = $currentToken['bracket_closer'];
        } elseif ($currentToken['code'] === T_MATCH) {
            $scopeOpener = $currentToken['scope_opener'];
            $scopeCloser = $currentToken['scope_closer'];
        } elseif ($currentToken['code'] === T_CLOSE_PARENTHESIS) {
            $scopeOpener = $currentToken['parenthesis_opener'];
            $scopeCloser = $currentToken['parenthesis_closer'];
            $owner = $tokens[$scopeOpener]['parenthesis_owner'] ?? null;
            $listOwners = [T_FUNCTION, T_CLOSURE, T_FN, T_USE, T_ANON_CLASS, T_ARRAY, T_LIST];

            if ($owner !== null && !in_array($tokens[$owner]['code'], $listOwners, strict: true)) {
                return;
            }

            if ($owner === null) {
                $previous = $phpcsFile->findPrevious(Tokens::EMPTY_TOKENS, $scopeOpener - 1, exclude: true);
                $callableTokens = [
                    ...Tokens::NAME_TOKENS,
                    T_VARIABLE,
                    T_SELF,
                    T_PARENT,
                    T_STATIC,
                    T_CONSTANT_ENCAPSED_STRING,
                    T_DOUBLE_QUOTED_STRING,
                    T_CLOSE_PARENTHESIS,
                    T_CLOSE_CURLY_BRACKET,
                    T_CLOSE_SQUARE_BRACKET,
                    T_CLOSE_SHORT_ARRAY,
                ];

                if ($previous === false || !in_array($tokens[$previous]['code'], $callableTokens, strict: true)) {
                    return;
                }
            }
        }

        if (isset($scopeOpener) && isset($scopeCloser)) {
            for ($index = $scopeCloser; $index >= $scopeOpener; $index--) {
                if ($tokens[$index]['code'] === T_WHITESPACE && $tokens[$index]['content'] === PHP_EOL) {
                    if (!in_array(needle: $tokens[$index - 1]['code'], haystack: [T_COMMA, T_SEMICOLON])) {
                        $phpcsFile->addFixableError(
                            error: 'Multi-line arrays, arguments and match expressions must have a trailing comma',
                            stackPtr: $index - 1,
                            code: 'TrailingCommaMultiline',
                        );
                        $phpcsFile->fixer->addContent(stackPtr: $index - 1, content: ',');
                    }

                    break;
                }
            }
        }
    }

    #[Override]
    public function register(): array
    {
        return [T_CLOSE_SHORT_ARRAY, T_MATCH, T_CLOSE_PARENTHESIS];
    }
}
