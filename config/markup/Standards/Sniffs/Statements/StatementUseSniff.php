<?php

declare(strict_types=1);

namespace Standards\Sniffs\Statements;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

final class StatementUseSniff implements Sniff
{
    private const string ERROR_MESSAGE = 'File have unused dependency %s';

    #[Override]
    public function process(File $phpcsFile, mixed $stackPtr): void
    {
        $tokens = $phpcsFile->getTokens();

        if (!$this->isImport($phpcsFile, $stackPtr)) {
            return;
        }

        $end = $phpcsFile->findNext(types: [T_SEMICOLON, T_CLOSE_TAG], start: $stackPtr + 1);

        if ($end === false) {
            return;
        }

        $namespace = $phpcsFile->getCondition($stackPtr, type: T_NAMESPACE);
        $namespaceEnd = $namespace !== false
            ? $tokens[$namespace]['scope_closer']
            : ($phpcsFile->findNext(types: T_NAMESPACE, start: $end + 1) ?: null);

        $aliases = $this->getImportAliases($phpcsFile, $stackPtr, $end);
        $unusedAliases = $this->getUnusedAliases(
            phpcsFile: $phpcsFile,
            aliases: $aliases,
            start: $end,
            end: $namespaceEnd,
        );

        if ($unusedAliases === []) {
            return;
        }

        if ($tokens[$end]['code'] === T_CLOSE_TAG || count($unusedAliases) < count($aliases)) {
            foreach ($unusedAliases as $aliasPtr) {
                $phpcsFile->addError(
                    error: self::ERROR_MESSAGE,
                    stackPtr: $aliasPtr,
                    code: 'StatementUse',
                    data: [$tokens[$aliasPtr]['content']],
                );
            }

            return;
        }

        $name = trim(string: $phpcsFile->getTokensAsString(start: $stackPtr + 1, length: $end - $stackPtr - 1));

        $fixable = $phpcsFile->addFixableError(
            error: self::ERROR_MESSAGE,
            stackPtr: $stackPtr,
            code: 'StatementUse',
            data: [$name],
        );

        if (!$fixable) {
            return;
        }

        $phpcsFile->fixer->beginChangeset();

        if (($tokens[$end + 1]['code'] ?? null) === T_WHITESPACE) {
            $end++;
        }

        for ($index = $stackPtr; $index <= $end; $index++) {
            $phpcsFile->fixer->replaceToken($index, content: '');
        }

        $phpcsFile->fixer->endChangeset();
    }

    #[Override]
    public function register(): array
    {
        return [T_USE];
    }

    private function isImport(File $phpcsFile, int $stackPtr): bool
    {
        return !isset($phpcsFile->getTokens()[$stackPtr]['parenthesis_owner'])
            && !$phpcsFile->hasCondition($stackPtr, types: Tokens::OO_SCOPE_TOKENS);
    }

    /**
     * @return array<string, int>
     */
    private function getImportAliases(File $phpcsFile, int $start, int $end): array
    {
        $tokens = $phpcsFile->getTokens();
        $first = $phpcsFile->findNext(types: Tokens::EMPTY_TOKENS, start: $start + 1, end: $end, exclude: true);
        $defaultKind = strtolower($tokens[$first]['content']);
        $group = $phpcsFile->findNext(types: T_OPEN_USE_GROUP, start: $start + 1, end: $end);
        $cursor = $group !== false ? $group : $start;
        $aliases = [];

        $separators = [T_COMMA, T_CLOSE_USE_GROUP, T_SEMICOLON, T_CLOSE_TAG];

        while ($separator = $phpcsFile->findNext($separators, start: $cursor + 1, end: $end + 1)) {
            $last = $phpcsFile->findPrevious(
                types: Tokens::EMPTY_TOKENS,
                start: $separator - 1,
                end: $cursor + 1,
                exclude: true,
            );

            if ($last !== false) {
                $name = $tokens[$last]['content'];
                $alias = ltrim(string: strrchr($name, needle: '\\') ?: $name, characters: '\\');
                $firstMember = $phpcsFile->findNext(
                    types: Tokens::EMPTY_TOKENS,
                    start: $cursor + 1,
                    end: $last + 1,
                    exclude: true,
                );
                $memberKind = strtolower($tokens[$firstMember]['content']);
                $kind = in_array($memberKind, haystack: ['function', 'const'], strict: true)
                    ? $memberKind
                    : $defaultKind;
                $prefix = match ($kind) {
                    'function' => 'function:',
                    'const' => 'const:',
                    default => 'class:',
                };
                $key = $kind === 'const' ? $alias : strtolower($alias);
                $aliases[$prefix . $key] = $last;
            }

            if ($tokens[$separator]['code'] !== T_COMMA) {
                break;
            }

            $cursor = $separator;
        }

        return $aliases;
    }

    /**
     * @param array<string, int> $aliases
     *
     * @return array<string, int>
     */
    private function getUnusedAliases(File $phpcsFile, array $aliases, int $start, ?int $end): array
    {
        $tokens = $phpcsFile->getTokens();
        $tokenCodes = [T_USE, T_STRING, T_DOC_COMMENT_STRING, T_NAME_QUALIFIED, T_DOC_COMMENT_WHITESPACE];
        $excludedPreviousCodes = [T_DOUBLE_COLON, T_FUNCTION, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR];

        while ($aliases !== [] && ($pointer = $phpcsFile->findNext($tokenCodes, start: $start + 1, end: $end))) {
            $start = $pointer;

            if ($tokens[$pointer]['code'] === T_USE && $this->isImport($phpcsFile, $pointer)) {
                $start = $phpcsFile->findNext(types: [T_SEMICOLON, T_CLOSE_TAG], start: $pointer + 1, end: $end);

                if ($start === false) {
                    break;
                }

                continue;
            }

            $previous = $phpcsFile->findPrevious(types: Tokens::EMPTY_TOKENS, start: $pointer - 1, exclude: true);

            if (in_array($tokens[$previous]['code'], $excludedPreviousCodes, strict: true)) {
                continue;
            }

            $isDoc = in_array(
                needle: $tokens[$pointer]['code'],
                haystack: [T_DOC_COMMENT_STRING, T_DOC_COMMENT_WHITESPACE],
                strict: true,
            );
            $content = $tokens[$pointer]['content'];

            if ($isDoc) {
                $content = preg_replace(pattern: '/\$[A-Za-z_][A-Za-z0-9_]*/', replacement: '', subject: $content);
            }

            $name = str_replace(search: ['[', ']', ' '], replace: '', subject: $content);

            if ($isDoc) {
                $name = preg_replace(pattern: '/\b[A-Za-z_][A-Za-z0-9_]*\??:(?!:)/', replacement: '', subject: $name);
            }

            $next = $phpcsFile->findNext(types: Tokens::EMPTY_TOKENS, start: $pointer + 1, exclude: true);

            if (!$isDoc && ($tokens[$next]['code'] ?? null) === T_EQUAL) {
                continue;
            }
            $isFunctionCall = !$isDoc
                && ($tokens[$next]['code'] ?? null) === T_OPEN_PARENTHESIS
                && $tokens[$previous]['code'] !== T_NEW
                && !isset($tokens[$pointer]['attribute_opener']);

            foreach (preg_split(pattern: '/[|&,<>{}:()]/', subject: $name) as $type) {
                $type = ltrim($type, characters: '?');
                $alias = strstr($type, needle: '\\', before_needle: true);

                $name = $alias !== false ? $alias : $type;
                $normalized = strtolower($name);

                if ($isFunctionCall && $alias === false) {
                    unset($aliases['function:' . $normalized]);

                    continue;
                }

                $isClass = $isDoc || $alias !== false
                    || $this->isClassReference($phpcsFile, $tokens, $pointer, $previous, $next);

                if ($isClass) {
                    unset($aliases['class:' . $normalized]);

                    continue;
                }

                unset($aliases['const:' . $name]);
            }
        }

        return $aliases;
    }

    /**
     * @param array<int, array<string, mixed>> $tokens
     */
    private function isClassReference(
        File $phpcsFile,
        array $tokens,
        int $pointer,
        int $previous,
        int|false $next,
    ): bool {
        $previousCode = $tokens[$previous]['code'];
        $nextCode = $tokens[$next]['code'] ?? null;
        $classKeywords = [T_NEW, T_INSTANCEOF, T_EXTENDS, T_IMPLEMENTS, T_USE, T_INSTEADOF, T_NULLABLE];
        $typeTokens = [T_TYPE_UNION, T_TYPE_INTERSECTION, T_TYPE_OPEN_PARENTHESIS, T_TYPE_CLOSE_PARENTHESIS];

        if ($this->isCatchType($tokens, $pointer)) {
            return true;
        }

        if (
            isset($tokens[$pointer]['attribute_opener'])
            || $nextCode === T_DOUBLE_COLON
            || $nextCode === T_VARIABLE
            || $nextCode === T_ELLIPSIS
            || ($previousCode === T_CONST && $nextCode === T_STRING)
            || in_array($previousCode, $classKeywords, strict: true)
            || in_array($previousCode, $typeTokens, strict: true)
            || in_array($nextCode, $typeTokens, strict: true)
        ) {
            return true;
        }

        if ($nextCode === T_BITWISE_AND) {
            foreach ($tokens[$pointer]['nested_parenthesis'] ?? [] as $opener => $closer) {
                $owner = $tokens[$opener]['parenthesis_owner'] ?? null;

                if (
                    $owner !== null
                    && in_array($tokens[$owner]['code'], haystack: [T_FUNCTION, T_CLOSURE, T_FN], strict: true)
                ) {
                    foreach ($phpcsFile->getMethodParameters($owner) as $parameter) {
                        if (
                            $parameter['type_hint_token'] !== false
                            && $pointer >= $parameter['type_hint_token']
                            && $pointer <= $parameter['type_hint_end_token']
                        ) {
                            return true;
                        }
                    }
                }
            }
        }

        if ($previousCode === T_COLON) {
            $beforeColon = $phpcsFile->findPrevious(types: Tokens::EMPTY_TOKENS, start: $previous - 1, exclude: true);
            $owner = $tokens[$beforeColon]['parenthesis_owner'] ?? null;

            return $owner !== null
                && in_array($tokens[$owner]['code'], haystack: [T_FUNCTION, T_CLOSURE, T_FN, T_USE], strict: true);
        }

        if ($previousCode === T_COMMA) {
            $headers = [T_EXTENDS, T_IMPLEMENTS, T_USE, T_OPEN_CURLY_BRACKET, T_CLOSE_CURLY_BRACKET, T_SEMICOLON];
            $header = $phpcsFile->findPrevious($headers, start: $pointer - 1);

            return $header !== false
                && in_array($tokens[$header]['code'], haystack: [T_EXTENDS, T_IMPLEMENTS, T_USE], strict: true);
        }

        return false;
    }

    /**
     * @param array<int, array<string, mixed>> $tokens
     */
    private function isCatchType(array $tokens, int $pointer): bool
    {
        $opener = array_key_last(array: $tokens[$pointer]['nested_parenthesis'] ?? []);
        $owner = $tokens[$opener ?? -1]['parenthesis_owner'] ?? -1;

        return ($tokens[$owner]['code'] ?? null) === T_CATCH;
    }
}
