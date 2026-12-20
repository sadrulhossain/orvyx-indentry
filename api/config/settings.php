<?php

/*
|--------------------------------------------------------------------------
| Settings
|--------------------------------------------------------------------------
|
| The only place settings are declared: key => definition. A definition has
|   type    string|text|email|boolean|integer|json|image|secret
|   default value used until the setting is edited (never stored just to hold it)
|   rules   Laravel validation rules for the value (PATCH sends only changed keys)
|   nested  rules for sub-keys of a json value, e.g. 'hours.*.closed'
|   public  true = included in GET /public/settings (secrets can never be public)
| Types: `image` settings are changed only through their upload endpoint; `secret`
| settings are stored encrypted, write-only (the API says whether one is set, never its value).
|
*/

return [

    'settings' => [
        'company_name' => ['type' => 'string', 'default' => 'My Company', 'public' => true, 'rules' => ['required', 'string', 'max:120']],
        'logo' => ['type' => 'image', 'default' => null, 'public' => true],
        'favicon' => ['type' => 'image', 'default' => null, 'public' => true],
        'address' => ['type' => 'text', 'default' => null, 'public' => true, 'rules' => ['nullable', 'string', 'max:500']],
        'phone' => ['type' => 'string', 'default' => null, 'public' => true, 'rules' => ['nullable', 'string', 'max:40']],
        'email' => ['type' => 'email', 'default' => null, 'public' => true, 'rules' => ['nullable', 'email', 'max:255']],
        'website' => ['type' => 'string', 'default' => null, 'public' => true, 'rules' => ['nullable', 'url', 'max:255']],
        'bank_accounts' => [
            'type' => 'json',
            'default' => [],
            'public' => false,
            'rules' => ['nullable', 'array', 'max:20'],
            'nested' => [
                'bank_accounts.*' => ['array:bank,branch,account_name,account_number,swift,currency'],
                'bank_accounts.*.bank' => ['required', 'string', 'max:120'],
                'bank_accounts.*.branch' => ['nullable', 'string', 'max:120'],
                'bank_accounts.*.account_name' => ['required', 'string', 'max:120'],
                'bank_accounts.*.account_number' => ['required', 'string', 'max:60'],
                'bank_accounts.*.swift' => ['nullable', 'string', 'max:20'],
                'bank_accounts.*.currency' => ['nullable', 'string', 'size:3'],
            ],
        ],
        'doc_header' => ['type' => 'text', 'default' => null, 'public' => false, 'rules' => ['nullable', 'string', 'max:1000']],
        'doc_footer' => ['type' => 'text', 'default' => null, 'public' => false, 'rules' => ['nullable', 'string', 'max:1000']],
        'base_currency' => ['type' => 'string', 'default' => 'USD', 'public' => true, 'rules' => ['required', 'string', 'size:3', 'uppercase']],
        'currency_symbol' => ['type' => 'string', 'default' => '$', 'public' => true, 'rules' => ['nullable', 'string', 'max:10']],
        'date_format' => ['type' => 'string', 'default' => 'd/m/Y', 'public' => true, 'rules' => ['required', 'in:d/m/Y,d-m-Y,Y-m-d,m/d/Y,d M Y']],
        // On only when the installation has a second locale (LOCALE_SUPPORTED); see config/locales.php.
        'second_language' => ['type' => 'boolean', 'default' => false, 'public' => true, 'rules' => ['boolean']],
    ],

];
