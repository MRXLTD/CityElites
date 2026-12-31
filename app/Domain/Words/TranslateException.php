<?php

namespace App\Domain\Words;

use RuntimeException;

/** Google Translate gave no text; the message is for the admin. */
final class TranslateException extends RuntimeException {}
