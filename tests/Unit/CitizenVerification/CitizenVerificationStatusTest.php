<?php

namespace Tests\Unit\CitizenVerification;

use App\Enums\CitizenVerificationStatus as S;
use PHPUnit\Framework\TestCase;

class CitizenVerificationStatusTest extends TestCase
{
    public function test_allowed_transitions(): void
    {
        $this->assertTrue(S::Pending->canMoveTo(S::UnderReview));
        $this->assertTrue(S::Pending->canMoveTo(S::Cancelled));
        $this->assertTrue(S::UnderReview->canMoveTo(S::Approved));
        $this->assertTrue(S::UnderReview->canMoveTo(S::Rejected));
        $this->assertTrue(S::Approved->canMoveTo(S::Revoked));
    }

    public function test_forbidden_transitions(): void
    {
        $this->assertFalse(S::Pending->canMoveTo(S::Approved), 'Upload alone must never approve.');
        $this->assertFalse(S::UnderReview->canMoveTo(S::Cancelled));
        $this->assertFalse(S::Rejected->canMoveTo(S::Approved));
        $this->assertFalse(S::Revoked->canMoveTo(S::Approved), 'A revoked verification is never restored.');
        $this->assertFalse(S::Cancelled->canMoveTo(S::Pending));
        $this->assertFalse(S::Approved->canMoveTo(S::Approved));
    }

    public function test_only_pending_and_under_review_are_active(): void
    {
        $active = array_values(array_filter(S::cases(), fn (S $s) => $s->isActive()));

        $this->assertSame([S::Pending, S::UnderReview], $active);
    }
}
