<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Redact;
use PHPUnit\Framework\TestCase;

final class RedactTest extends TestCase
{
    public function test_credentials_are_removed_from_error_messages(): void
    {
        $message = 'cURL error 28: timeout for https://graph.facebook.com/v27.0/ads_archive?access_token=EAAB123secret&search_terms=wine';

        $this->assertSame(
            'cURL error 28: timeout for https://graph.facebook.com/v27.0/ads_archive?access_token=[redacted]&search_terms=wine',
            Redact::secrets($message),
        );
        $this->assertSame('Authorization: Bearer [redacted]', Redact::secrets('Authorization: Bearer abc.def-ghi'));
        $this->assertSame('https://x.test/?key=[redacted]', Redact::secrets('https://x.test/?key=AIzaSy123'));
        $this->assertSame('No credentials here.', Redact::secrets('No credentials here.'));
    }
}
