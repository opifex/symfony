<?php

declare(strict_types=1);

namespace Standards\Sniffs\Classes;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

final class ClassBraceSniff implements Sniff
{
    private const array LINE_IGNORED_TOKENS = [T_WHITESPACE, T_INLINE_HTML];

    #[Override]
    public function process(File $phpcsFile, mixed $stackPtr): void
    {
        $tokens = $phpcsFile->getTokens();

        if (!isset($tokens[$stackPtr]['scope_closer'])) {
            return;
        }

        $scopeOpener = $tokens[$stackPtr]['scope_opener'];
        $scopeCloser = $tokens[$stackPtr]['scope_closer'];

        $scopeCode = $tokens[$stackPtr]['code'];

        if ($scopeCode === T_ANON_CLASS) {
            $bodyContent = $phpcsFile->findNext(
                types: T_WHITESPACE,
                start: $scopeOpener + 1,
                end: $scopeCloser,
                exclude: true,
            );

            if ($bodyContent === false) {
                $this->collapseToSingleLine($phpcsFile, $tokens, $scopeOpener, $scopeCloser);

                return;
            }
        }

        $lineStart = $phpcsFile->findFirstOnLine(types: self::LINE_IGNORED_TOKENS, start: $stackPtr, exclude: true);

        while (
            $tokens[$lineStart]['code'] === T_CONSTANT_ENCAPSED_STRING
            && $tokens[$lineStart - 1]['code'] === T_CONSTANT_ENCAPSED_STRING
        ) {
            $lineStart = $phpcsFile->findFirstOnLine(
                types: self::LINE_IGNORED_TOKENS,
                start: $lineStart - 1,
                exclude: true,
            );
        }

        $startColumn = $tokens[$lineStart]['column'];
        $lastContent = $phpcsFile->findPrevious(
            types: [T_INLINE_HTML, T_WHITESPACE, T_OPEN_TAG],
            start: $scopeCloser - 1,
            end: $scopeOpener,
            exclude: true,
        );

        $closerLineStart = $scopeCloser;

        while ($tokens[$closerLineStart]['column'] > 1) {
            $closerLineStart--;
        }

        $isClosingLineInlineHtml = $tokens[$closerLineStart]['code'] === T_INLINE_HTML;
        $hasContentBeforeClosingBrace = $tokens[$lastContent]['line'] === $tokens[$scopeCloser]['line']
            || $isClosingLineInlineHtml;

        if ($hasContentBeforeClosingBrace) {
            $fix = $phpcsFile->addFixableError(
                error: 'Closing brace must be on a line by itself',
                stackPtr: $scopeCloser,
                code: 'ContentBefore',
            );

            if ($fix === true) {
                $phpcsFile->fixer->addNewlineBefore($scopeCloser);
            }

            return;
        }

        $closerLineStart = $phpcsFile->findFirstOnLine(
            types: self::LINE_IGNORED_TOKENS,
            start: $scopeCloser,
            exclude: true,
        );
        $braceIndent = $tokens[$closerLineStart]['column'];

        $isSwitchBranch = $scopeCode === T_DEFAULT || $scopeCode === T_CASE;
        $closingBraceNeedsReindent = !$isSwitchBranch && $braceIndent !== $startColumn;

        if ($closingBraceNeedsReindent) {
            $fix = $phpcsFile->addFixableError(
                error: 'Closing brace indented incorrectly; expected %s spaces, found %s',
                stackPtr: $scopeCloser,
                code: 'Indent',
                data: [$startColumn - 1, $braceIndent - 1],
            );

            if ($fix === true) {
                $diff = $startColumn - $braceIndent;

                if ($diff > 0) {
                    $indent = str_repeat(string: ' ', times: $diff);

                    if ($tokens[$closerLineStart]['code'] === T_OPEN_TAG) {
                        $closerLineStart = $scopeCloser;
                        $indent = $phpcsFile->eolChar . $indent;
                    }

                    $phpcsFile->fixer->addContentBefore($closerLineStart, $indent);

                    return;
                }

                $indent = $tokens[$closerLineStart - 1]['content'];
                $phpcsFile->fixer->replaceToken(
                    stackPtr: $closerLineStart - 1,
                    content: substr($indent, offset: 0, length: $diff),
                );
            }
        }
    }

    #[Override]
    public function register(): array
    {
        return Tokens::SCOPE_OPENERS;
    }

    /**
     * @param array<int, array<string, mixed>> $tokens
     */
    private function collapseToSingleLine(File $phpcsFile, array $tokens, int $scopeOpener, int $scopeCloser): void
    {
        if ($tokens[$scopeOpener]['line'] === $tokens[$scopeCloser]['line']) {
            return;
        }

        $fix = $phpcsFile->addFixableError(
            error: 'Empty anonymous class body must be on a single line',
            stackPtr: $scopeOpener,
            code: 'EmptyBodyMultiLine',
        );

        if ($fix !== true) {
            return;
        }

        $phpcsFile->fixer->beginChangeset();

        for ($i = $scopeOpener + 1; $i < $scopeCloser; $i++) {
            $phpcsFile->fixer->replaceToken($i, content: '');
        }

        $phpcsFile->fixer->endChangeset();
    }
}
