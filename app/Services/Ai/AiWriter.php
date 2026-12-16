<?php

namespace App\Services\Ai;

use App\Services\Ai\Data\AiPrompt;
use App\Services\Ai\Data\AiResult;

/**
 * Sends one prompt to a text model. FakeAiWriter (AI_DRIVER=fake) or
 * SdkAiWriter (laravel/ai). Implementations throw on any provider failure;
 * ComposerAssistant refunds the reservation then.
 */
interface AiWriter
{
    public function write(AiPrompt $prompt): AiResult;
}
