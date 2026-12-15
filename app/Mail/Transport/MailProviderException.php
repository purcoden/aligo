<?php

namespace App\Mail\Transport;

use Symfony\Component\Mailer\Exception\TransportException;
use Throwable;

/**
 * Exception terstruktur untuk kegagalan pengiriman email pada provider API
 * (Resend / Brevo) agar orchestrator failover dapat membedakan kegagalan
 * yang layak dialihkan ke provider cadangan vs yang harus berhenti.
 */
class MailProviderException extends TransportException
{
    public const CATEGORY_RATE_LIMITED = 'rate_limited';

    public const CATEGORY_QUOTA_EXCEEDED = 'quota_exceeded';

    public const CATEGORY_AUTH_ERROR = 'auth_error';

    public const CATEGORY_INVALID_SENDER_OR_DOMAIN = 'invalid_sender_or_domain';

    public const CATEGORY_PROVIDER_UNAVAILABLE = 'provider_unavailable';

    public const CATEGORY_AMBIGUOUS_TIMEOUT = 'ambiguous_timeout';

    public const CATEGORY_INVALID_RECIPIENT_OR_CONTENT = 'invalid_recipient_or_content';

    public const CATEGORY_SECURITY_BLOCKED = 'security_blocked';

    private const FALLBACK_ELIGIBLE = [
        self::CATEGORY_RATE_LIMITED,
        self::CATEGORY_QUOTA_EXCEEDED,
        self::CATEGORY_AUTH_ERROR,
        self::CATEGORY_PROVIDER_UNAVAILABLE,
    ];

    public function __construct(
        public readonly string $provider,
        public readonly string $category,
        string $message,
        public readonly ?int $httpStatus = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus ?? 0, $previous);
    }

    public function shouldFallback(): bool
    {
        return in_array($this->category, self::FALLBACK_ELIGIBLE, true);
    }
}
