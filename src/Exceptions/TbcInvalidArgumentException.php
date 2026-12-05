<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

/**
 * Thrown before any request is sent when the arguments break a documented rule.
 */
final class TbcInvalidArgumentException extends TbcSdkException
{
    /**
     * @param  list<string>  $errors  Every rule that was broken.
     */
    public function __construct(string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }

    /**
     * @param  list<string>  $errors
     */
    public static function fromErrors(string $subject, array $errors): self
    {
        return new self($subject.': '.implode(' ', $errors), $errors);
    }
}
