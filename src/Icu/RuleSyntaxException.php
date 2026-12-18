<?php

declare(strict_types=1);

namespace Voku\Transliterator\Icu;

/**
 * A rule that ICU's TransliteratorParser rejects, with ICU's error code and the offset its UParseError reports.
 *
 * @internal
 */
final class RuleSyntaxException extends \InvalidArgumentException
{
    /** The offset is not known yet: the enclosing rule or section sets it. */
    public const UNSET = -1;

    /** ICU sets only the error code, not the parse error. */
    public const NO_POSITION = -2;

    /**
     * ICU's UErrorCode name, like "U_MISSING_OPERATOR".
     *
     * @var string
     */
    public $icuCode;

    /**
     * Code point offset into the rules, or UNSET / NO_POSITION.
     *
     * @var int
     */
    public $offset;

    /**
     * The masking and the masked rule, which ICU reports (cut to 15 UTF-16 code units) without an offset.
     *
     * @var string|null
     */
    public $preContext;

    /**
     * @var string|null
     */
    public $postContext;

    public function __construct(string $icuCode, string $message = '', int $offset = self::UNSET)
    {
        parent::__construct($message !== '' ? $message : $icuCode);
        $this->icuCode = $icuCode;
        $this->offset = $offset;
    }

    /**
     * Sets the offset if no inner scope did.
     */
    public function at(int $offset): self
    {
        if ($this->offset === self::UNSET) {
            $this->offset = $offset;
        }

        return $this;
    }
}
