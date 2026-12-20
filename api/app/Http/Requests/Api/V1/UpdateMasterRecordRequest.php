<?php

namespace App\Http\Requests\Api\V1;

class UpdateMasterRecordRequest extends MasterRecordRequest
{
    protected function ability(): string
    {
        return 'update';
    }

    protected function partial(): bool
    {
        return true;
    }
}
