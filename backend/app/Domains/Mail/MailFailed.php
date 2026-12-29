<?php

namespace App\Domains\Mail;

use RuntimeException;

/** Its message is in Dutch and may be shown in the CMS. */
final class MailFailed extends RuntimeException {}
