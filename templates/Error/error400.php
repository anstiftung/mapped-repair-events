<?php
declare(strict_types=1);
if (isset($code) && (int) $code === 429) {
    echo $this->element('error', ['message' => 'Zu viele Anmeldeversuche. Bitte versuche es in 15 Minuten erneut.']);
} else {
    echo $this->element('error', ['message' => 'Diese Seite wurde nicht gefunden.']);
}
