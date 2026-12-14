<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Services\Translation\TranslatedComment;
use App\Services\Translation\TranslationFailed;

interface CommentTranslator
{
    /**
     * Translate a visitor's comment into every interface language.
     *
     * @param  string|null  $about  What the comment is about, in English: helps to read a terse comment correctly.
     *
     * @throws TranslationFailed
     */
    public function translate(string $comment, ?string $about = null): TranslatedComment;
}
