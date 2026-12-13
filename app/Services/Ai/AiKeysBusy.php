<?php

namespace App\Services\Ai;

use RuntimeException;

/** Every key for a provider is resting after reaching its limit. The message is safe to show. */
class AiKeysBusy extends RuntimeException {}
