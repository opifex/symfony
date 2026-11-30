<?php

declare(strict_types=1);

namespace Standards\Sniffs\Methods;

use Override;
use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;
use PhpParser\ErrorHandler\Collecting;
use PhpParser\Node;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Return_;
use PhpParser\ParserFactory;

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

        $opener = $tokens[$stackPtr]['scope_opener'];
        $closer = $tokens[$stackPtr]['scope_closer'];
        $body = $phpcsFile->getTokensAsString(start: $opener + 1, length: $closer - $opener - 1, origContent: true);
        if (stripos($body, needle: 'return') === false && stripos($body, needle: 'yield') === false) {
            return false;
        }

        $parser = new ParserFactory()->createForNewestSupportedVersion();
        $nodes = $parser->parse(code: '<?php ' . $body, errorHandler: new Collecting());

        return $this->containsReturnedValue($nodes);
    }

    private function containsReturnedValue(mixed $value): bool
    {
        if ($value instanceof Return_) {
            return $value->expr !== null;
        }

        if ($value instanceof Yield_ || $value instanceof YieldFrom) {
            return true;
        }

        if ($value instanceof FunctionLike || $value instanceof ClassLike) {
            return false;
        }

        if ($value instanceof Node) {
            return array_any(
                array: $value->getSubNodeNames(),
                callback: fn (string $name): bool => $this->containsReturnedValue($value->{$name}),
            );
        }

        return is_array($value) && array_any($value, callback: $this->containsReturnedValue(...));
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
