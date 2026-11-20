<?php

namespace App\Livewire\Forms;

use App\Enums\Role;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Password;
use Livewire\Form;

/**
 * Validation for creating/editing users (plays the role of a Form Request for Livewire).
 */
class UserForm extends Form
{
    public ?User $user = null;

    public string $name = '';

    public string $email = '';

    public string $role = 'staff';

    public string $locale = 'bn';

    public string $password = '';

    public bool $is_active = true;

    public function setUser(User $user): void
    {
        $this->user = $user;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->role = $user->role->value;
        $this->locale = $user->locale;
        $this->is_active = $user->is_active;
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($this->user?->id)],
            'role' => ['required', new Enum(Role::class)],
            'locale' => ['required', Rule::in(SetLocale::SUPPORTED)],
            // Required for new users; optional on edit (empty = keep current password).
            'password' => [$this->user ? 'nullable' : 'required', 'string', Password::defaults()],
            'is_active' => ['boolean'],
        ];
    }

    /** @return array<string, mixed> */
    protected function validationAttributes(): array
    {
        return [
            'name' => __('users.name'),
            'email' => __('users.email'),
            'role' => __('users.role'),
            'locale' => __('users.language'),
            'password' => __('users.password'),
        ];
    }

    /** @return array<string, mixed> validated data ready for User::fill() */
    public function data(): array
    {
        $this->email = strtolower(trim($this->email));
        $data = $this->validate();

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        return $data;
    }
}
