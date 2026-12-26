<?php

namespace App\Actions\Recruiting;

use App\Actions\Supporter\ManageDiscountCodes;
use App\Models\User;

/**
 * The one "recruit or discount code" box, and the /r/{code} link that fills it in. Either kind of code works in both.
 */
class HandleCodes
{
    /**
     * The session keys holding a visitor's codes until they sign up. One of each kind can be kept.
     */
    public const RECRUIT_SESSION_KEY = 'referral_code';

    public const DISCOUNT_SESSION_KEY = 'discount_code';

    public function __construct(
        private ManageRecruits $manageRecruits,
        private ManageDiscountCodes $manageDiscountCodes,
    ) {}

    /**
     * Keep a visitor's code until they sign up. Returns false for a code that doesn't work.
     */
    public function remember(string $code): bool
    {
        if ($discountCode = $this->manageDiscountCodes->find($code)) {
            session()->put(self::DISCOUNT_SESSION_KEY, $discountCode->code);

            return true;
        }

        if ($recruiter = $this->manageRecruits->recruiterFor($code)) {
            session()->put(self::RECRUIT_SESSION_KEY, $recruiter->referral_code);

            return true;
        }

        return false;
    }

    /**
     * The code to show in the sign-up form's box.
     */
    public function remembered(): string
    {
        return session(self::DISCOUNT_SESSION_KEY) ?? session(self::RECRUIT_SESSION_KEY) ?? '';
    }

    public function forget(): void
    {
        session()->forget([self::DISCOUNT_SESSION_KEY, self::RECRUIT_SESSION_KEY]);
    }

    /**
     * Use the remembered codes for a survivor who just signed up.
     */
    public function applyToSignUp(User $user): void
    {
        $this->manageRecruits->record($user, $this->manageRecruits->recruiterFor(session()->pull(self::RECRUIT_SESSION_KEY)));

        if ($discountCode = $this->manageDiscountCodes->find(session()->pull(self::DISCOUNT_SESSION_KEY))) {
            $this->manageDiscountCodes->claim($user, $discountCode);
        }
    }

    /**
     * Use a code entered by a signed-in survivor. Returns what it did, or null if it doesn't work.
     */
    public function applyToUser(User $user, string $code): ?string
    {
        if ($discountCode = $this->manageDiscountCodes->find($code)) {
            return $this->manageDiscountCodes->claim($user, $discountCode) ? 'Code added: '.$discountCode->offer().'.' : null;
        }

        return $this->manageRecruits->recordLate($user, $code) ? 'Thanks! Your friend will get the credit, and Fresh Boots is on your radio.' : null;
    }
}
