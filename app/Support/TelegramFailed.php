<?php

namespace App\Support;

use RuntimeException;

/** Carries no request details, because Telegram's address contains the secret bot token. */
class TelegramFailed extends RuntimeException {}
