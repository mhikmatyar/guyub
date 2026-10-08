<?php

namespace App\Services\WhatsApp;

use RuntimeException;

/**
 * Pengiriman lewat WA gateway gagal. Pesannya aman dicatat (tanpa token).
 */
class WhatsAppGatewayException extends RuntimeException {}
