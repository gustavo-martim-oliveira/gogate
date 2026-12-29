<?php

return [
    'required' => 'Поле :attribute обязательно для заполнения.',
    'email' => 'Поле :attribute должно быть корректным адресом электронной почты.',
    'string' => 'Поле :attribute должно быть строкой.',
    'integer' => 'Поле :attribute должно быть целым числом.',
    'min' => ['numeric' => 'Поле :attribute должно быть не меньше :min.', 'string' => 'Поле :attribute должно содержать не менее :min символов.', 'array' => 'Поле :attribute должно содержать не менее :min элементов.'],
    'max' => ['numeric' => 'Поле :attribute не должно быть больше :max.', 'string' => 'Поле :attribute не должно содержать более :max символов.', 'array' => 'Поле :attribute не должно содержать более :max элементов.'],
    'same' => 'Поля :attribute и :other должны совпадать.',
];
