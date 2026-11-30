<?php

declare(strict_types=1);

namespace Standards\Sniffs\Whitespaces;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

final class ControlStructureSniff implements Sniff
{
    private const array STRUCTURES = [T_IF, T_FOR, T_FOREACH, T_WHILE, T_DO, T_SWITCH, T_TRY];

    private const array BOUNDARIES = [
        T_OPEN_TAG,
        T_OPEN_TAG_WITH_ECHO,
        T_CLOSE_TAG,
        T_INLINE_HTML,
        T_OPEN_CURLY_BRACKET,
        T_CLOSE_CURLY_BRACKET,
        T_COLON,
        T_ENDIF,
        T_ENDFOR,
        T_ENDFOREACH,
        T_ENDWHILE,
        T_ENDSWITCH,
        T_ELSE,
        T_ELSEIF,
        T_CATCH,
        T_FINALLY,
        T_CASE,
        T_DEFAULT,
    ];

    #[Override]
    public function register(): array
    {
        return self::STRUCTURES;
    }

    #[Override]
    public function process(File $phpcsFile, mixed $stackPtr): void
    {
        $tokens = $phpcsFile->getTokens();
        $previous = $phpcsFile->findPrevious(types: Tokens::EMPTY_TOKENS, start: $stackPtr - 1, exclude: true);

        if ($tokens[$stackPtr]['code'] === T_IF && ($tokens[$previous]['code'] ?? null) === T_ELSE) {
            return;
        }

        if ($previous !== false && $this->isUnbracedBody($phpcsFile, $previous)) {
            return;
        }

        $end = $this->structureEnd($phpcsFile, $stackPtr);

        if ($end === false) {
            return;
        }

        $start = $this->leadingCommentStart($phpcsFile, $stackPtr);
        $before = $phpcsFile->findPrevious(types: T_WHITESPACE, start: $start - 1, exclude: true);
        $beforeCode = $phpcsFile->findPrevious(types: Tokens::EMPTY_TOKENS, start: $start - 1, exclude: true);

        if ($before !== false && $beforeCode !== false && !$this->isBoundary($phpcsFile, $beforeCode, before: true)) {
            $this->requireBlankLine($phpcsFile, $before, $start, $stackPtr, code: 'MissingBefore');
        }

        $afterCode = $phpcsFile->findNext(types: Tokens::EMPTY_TOKENS, start: $end + 1, exclude: true);

        if ($afterCode !== false && !$this->isBoundary($phpcsFile, $afterCode, before: false)) {
            $after = $this->leadingCommentStart($phpcsFile, $afterCode);
            $left = $phpcsFile->findPrevious(types: T_WHITESPACE, start: $after - 1, exclude: true);
            $this->requireBlankLine($phpcsFile, $left, $after, $end, code: 'MissingAfter');
        }
    }

    private function structureEnd(File $file, int $start): int|false
    {
        $tokens = $file->getTokens();
        $kind = $tokens[$start]['code'];
        $current = $start;

        while (isset($tokens[$current]['scope_closer'], $tokens[$current]['scope_opener'])) {
            $end = $tokens[$current]['scope_closer'];

            if (in_array($tokens[$end]['code'], haystack: [T_ELSEIF, T_ELSE], strict: true)) {
                $current = $end;

                continue;
            }

            $next = $file->findNext(types: Tokens::EMPTY_TOKENS, start: $end + 1, exclude: true);
            $nextCode = $tokens[$next]['code'] ?? null;

            if ($kind === T_DO) {
                $end = $nextCode === T_WHILE ? ($tokens[$next]['parenthesis_closer'] ?? false) : false;

                return $end === false ? false : $this->terminator($file, $end);
            }

            $continues = ($kind === T_IF && in_array($nextCode, haystack: [T_ELSE, T_ELSEIF], strict: true))
                || ($kind === T_TRY && in_array($nextCode, haystack: [T_CATCH, T_FINALLY], strict: true));

            if (!$continues) {
                return $tokens[$tokens[$current]['scope_opener']]['code'] === T_COLON
                    ? $this->terminator($file, $end) : $end;
            }

            $current = $next;

            if ($nextCode === T_ELSE && !isset($tokens[$current]['scope_closer'])) {
                $current = $file->findNext(types: Tokens::EMPTY_TOKENS, start: $current + 1, exclude: true);

                if (($tokens[$current]['code'] ?? null) !== T_IF) {
                    return false;
                }
            }
        }

        return false;
    }

    private function terminator(File $file, int $end): int|false
    {
        $next = $file->findNext(types: Tokens::EMPTY_TOKENS, start: $end + 1, exclude: true);

        return match ($file->getTokens()[$next]['code'] ?? null) {
            T_SEMICOLON => $next,
            T_CLOSE_TAG => $end,
            default => false,
        };
    }

    private function isUnbracedBody(File $file, int $previous): bool
    {
        $tokens = $file->getTokens();
        $token = $tokens[$previous];
        $owner = $token['parenthesis_owner'] ?? null;

        if ($owner !== null && $token['code'] === T_CLOSE_PARENTHESIS) {
            return in_array($tokens[$owner]['code'], haystack: [...self::STRUCTURES, T_ELSEIF, T_DECLARE], strict: true)
                && !isset($tokens[$owner]['scope_opener']);
        }

        return in_array($token['code'], haystack: [T_DO, T_ELSE], strict: true) && !isset($token['scope_opener']);
    }

    private function isBoundary(File $file, int $pointer, bool $before): bool
    {
        $tokens = $file->getTokens();
        $token = $tokens[$pointer];
        $condition = $token['scope_condition'] ?? null;

        if (
            $before
            && ($token['scope_opener'] ?? null) === $pointer
            && in_array($tokens[$condition]['code'] ?? null, haystack: [T_CASE, T_DEFAULT], strict: true)
        ) {
            return true;
        }

        return !($before && $token['code'] === T_CLOSE_CURLY_BRACKET)
            && in_array($token['code'], haystack: self::BOUNDARIES, strict: true);
    }

    private function leadingCommentStart(File $file, int $start): int
    {
        $tokens = $file->getTokens();
        $previous = $file->findPrevious(types: T_WHITESPACE, start: $start - 1, exclude: true);

        while ($previous !== false && isset(Tokens::COMMENT_TOKENS[$tokens[$previous]['code']])) {
            if ($tokens[$start]['line'] > $this->endLine($tokens[$previous]) + 1) {
                break;
            }

            $comment = $this->commentStart($file, $previous);
            $before = $file->findPrevious(types: T_WHITESPACE, start: $comment - 1, exclude: true);

            if ($before !== false && $this->endLine($tokens[$before]) === $tokens[$comment]['line']) {
                break;
            }

            $start = $comment;
            $previous = $before;
        }

        return $start;
    }

    private function commentStart(File $file, int $pointer): int
    {
        $tokens = $file->getTokens();

        if (isset($tokens[$pointer]['comment_opener'])) {
            return $tokens[$pointer]['comment_opener'];
        }

        $first = $pointer;

        while ($first > 0 && isset(Tokens::COMMENT_TOKENS[$tokens[$first - 1]['code']])) {
            $first--;
        }

        $start = $first;
        $inBlock = false;

        for ($index = $first; $index <= $pointer; $index++) {
            $content = ltrim(string: $tokens[$index]['orig_content'] ?? $tokens[$index]['content']);

            if (!$inBlock) {
                $start = $index;
                $inBlock = str_starts_with($content, needle: '/*');
            }

            if ($inBlock && str_contains($content, needle: '*/')) {
                $inBlock = false;
            }
        }

        return $start;
    }

    /** @param array<string, mixed> $token */
    private function endLine(array $token): int
    {
        $content = $token['orig_content'] ?? $token['content'];

        return $token['line'] + preg_match_all(pattern: '/\r\n|\r|\n/', subject: rtrim($content, characters: "\r\n"));
    }

    private function lineIndent(File $file, int $pointer): string
    {
        $tokens = $file->getTokens();
        $start = $pointer;

        while ($start > 0 && $tokens[$start - 1]['line'] === $tokens[$pointer]['line']) {
            $start--;
        }

        $prefix = $file->getTokensAsString($start, length: $pointer - $start, origContent: true);
        preg_match(pattern: '/^[\t ]*/', subject: $prefix, matches: $matches);

        return $matches[0];
    }

    private function requireBlankLine(File $file, int $left, int $right, int $reportAt, string $code): void
    {
        $tokens = $file->getTokens();
        $content = $tokens[$left]['orig_content'] ?? $tokens[$left]['content'];
        $trailing = rtrim($content, characters: "\r\n")
                |> strlen(...)
                |> (fn($x) => substr($content, offset: $x));
        $gap = $file->getTokensAsString(start: $left + 1, length: $right - $left - 1, origContent: true);
        $leftBreaks = preg_match_all(pattern: '/\r\n|\r|\n/', subject: $trailing);

        $gapBreaks = preg_match_all(pattern: '/\r\n|\r|\n/', subject: $gap);

        if ($leftBreaks + $gapBreaks >= 2) {
            return;
        }

        $fixable = $file->addFixableError(
            error: 'A blank line is required %s the control structure',
            stackPtr: $reportAt,
            code: $code,
            data: [$code === 'MissingBefore' ? 'before' : 'after'],
        );

        if (!$fixable) {
            return;
        }

        $indent = $gapBreaks === 0 ? $this->lineIndent($file, $right)
            : preg_replace(pattern: '/^.*(?:\r\n|\r|\n)/s', replacement: '', subject: $gap);
        $replacement = str_repeat($file->eolChar, times: 2 - $leftBreaks) . $indent;

        if ($right === $left + 1) {
            $file->fixer->addContent($left, $replacement);

            return;
        }

        $file->fixer->beginChangeset();
        $file->fixer->replaceToken(stackPtr: $left + 1, content: $replacement);

        for ($pointer = $left + 2; $pointer < $right; $pointer++) {
            $file->fixer->replaceToken($pointer, content: '');
        }

        $file->fixer->endChangeset();
    }
}
