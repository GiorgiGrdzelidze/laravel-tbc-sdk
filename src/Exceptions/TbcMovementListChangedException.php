<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

/**
 * Thrown by the movements stream when the list changed while its pages were
 * read: a movement came back on a second page and the pages ended before
 * `total` different movements were received, so one may have been skipped.
 *
 * The movements yielded so far are valid. Read the stream again to get the rest.
 */
final class TbcMovementListChangedException extends TbcSdkException
{
    public function __construct(
        public readonly int $received,
        public readonly int $total,
    ) {
        parent::__construct(
            "The TBC movement list changed while it was read: {$received} different movements came back where {$total} were announced, and at least one came twice. Read the list again.",
        );
    }
}
