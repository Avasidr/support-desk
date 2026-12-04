<?php

namespace Tests\Unit;

use App\Services\Notifications\TicketChange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TicketChangeTest extends TestCase
{
    public static function channels(): iterable
    {
        foreach (['CREATED', 'ASSIGNED', 'PUBLIC_REPLY', 'DEPARTMENT_CHANGED', 'CLOSED', 'REOPENED'] as $kind) {
            yield $kind => [$kind, true];
        }
        foreach (['INTERNAL_NOTE', 'PUBLIC_ATTACHMENT', 'INTERNAL_ATTACHMENT', 'PRIORITY_CHANGED', 'CATEGORY_CHANGED', 'UNASSIGNED', 'STATUS_CHANGED'] as $kind) {
            yield $kind => [$kind, false];
        }
    }

    #[DataProvider('channels')]
    public function test_mail_matrix(string $kind, bool $expected): void
    {
        $this->assertSame($expected, (new TicketChange($kind, 'activity', 1))->sendsMail());
    }
}
