<?php

namespace App\Services\Integrations;

use RuntimeException;

/** A sync failure whose message is safe to show the merchant as-is. */
class IntegrationException extends RuntimeException {}
