<?php

namespace App\Domain\SupportDesk;

use App\Domain\Messaging\MessagingException;

/** A refused Support action (rendered like a chat refusal: {error:{code,message}}). */
class SupportDeskException extends MessagingException {}
