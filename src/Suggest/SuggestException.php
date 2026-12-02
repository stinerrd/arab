<?php

declare(strict_types=1);

namespace Arab\Suggest;

use RuntimeException;

/** Текст исключения показывается пользователю — без ключей и ответов API. */
final class SuggestException extends RuntimeException
{
}
