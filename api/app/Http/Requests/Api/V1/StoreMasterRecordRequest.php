<?php

namespace App\Http\Requests\Api\V1;

class StoreMasterRecordRequest extends MasterRecordRequest
{
    protected function ability(): string
    {
        return 'create';
    }

    protected function partial(): bool
    {
        return false;
    }
}
