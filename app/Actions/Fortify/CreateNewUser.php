<?php

namespace App\Actions\Fortify;

use App\Actions\Recruiting\HandleCodes;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(private HandleCodes $codes) {}

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'code' => ['nullable', 'string', 'max:32'],
        ])->validate();

        if (blank($input['code'] ?? null)) {
            $this->codes->forget();
        } elseif (! $this->codes->remember($input['code'])) {
            throw ValidationException::withMessages(['code' => 'This code isn\'t right or has ended. Check it, or leave it empty.']);
        }

        $defaultRole = Role::query()
            ->select(['id'])
            ->where('key', 'user')
            ->firstOrFail();

        $user = User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
            'role_id' => $defaultRole->id,
        ]);

        $this->codes->applyToSignUp($user);

        return $user;
    }
}
