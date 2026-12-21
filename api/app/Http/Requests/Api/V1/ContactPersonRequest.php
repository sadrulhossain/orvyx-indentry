<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Buyer;
use App\Models\ContactPerson;
use App\Models\Principal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/** A contact person of a buyer or a principal: allowed to whoever may update that party (403 comes before validation). */
class ContactPersonRequest extends FormRequest
{
    public function authorize(): bool
    {
        $contact = $this->route('contact');
        $owner = $contact instanceof ContactPerson ? $contact->contactable : $this->owner();

        return $owner !== null && ($this->user()?->can('update', $owner) ?? false);
    }

    private function owner(): ?Model
    {
        $class = ['buyers' => Buyer::class, 'principals' => Principal::class][(string) $this->route('party')] ?? null;

        return $class === null ? null : $class::query()->find($this->route('id'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $some = $this->isMethod('POST') ? [] : ['sometimes'];

        return [
            'name' => [...$some, 'required', 'string', 'max:120'],
            'designation' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }
}
