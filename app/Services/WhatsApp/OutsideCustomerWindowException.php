<?php

namespace App\Services\WhatsApp;

use RuntimeException;

/** Texto libre fuera de las 24 h desde el último mensaje del cliente: hay que usar plantilla. */
class OutsideCustomerWindowException extends RuntimeException {}
