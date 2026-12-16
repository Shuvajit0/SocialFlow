<?php

namespace App\Services\Agent\Exceptions;

use RuntimeException;

/**
 * A tool call the agent may not make (limit reached, unknown channel...).
 * The message goes back to the model and into the step log.
 */
class ToolRefused extends RuntimeException {}
