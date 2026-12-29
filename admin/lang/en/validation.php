<?php

return [
    'required' => 'The :attribute field is required.',
    'email' => 'The :attribute field must be a valid email address.',
    'string' => 'The :attribute field must be text.',
    'integer' => 'The :attribute field must be an integer.',
    'min' => ['numeric' => 'The :attribute field must be at least :min.', 'string' => 'The :attribute field must be at least :min characters.', 'array' => 'The :attribute field must have at least :min items.'],
    'max' => ['numeric' => 'The :attribute field must not be greater than :max.', 'string' => 'The :attribute field must not exceed :max characters.', 'array' => 'The :attribute field must not exceed :max items.'],
    'same' => 'The :attribute and :other fields must match.',
];
