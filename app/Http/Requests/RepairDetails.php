<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One set of rules for the API and the board. */
class RepairDetails extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public static function check(): array
    {
        return [
            'area' => ['required', Rule::in(config()->array('fairshare.areas'))],
            'skill' => ['required', Rule::in(config()->array('fairshare.skills'))],
            'details' => ['required', 'string', 'max:500'],
            'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before:+1 year'],
        ];
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return self::check();
    }
}
