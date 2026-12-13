<?php

namespace App\Services\Ai;

/** The model could not be used right now (no key, API down, circuit open, unusable reply). Callers fall back to rules and history. */
class AiUnavailable extends \RuntimeException {}
