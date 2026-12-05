<?php

declare(strict_types=1);

namespace GiorgiGrdzelidze\TbcSdk\Exceptions;

/**
 * Thrown when a successful answer is not a JSON object, or lacks a field the SDK
 * needs to return a true result. Nothing is guessed in its place.
 */
final class TbcUnexpectedResponseException extends TbcSdkException {}
