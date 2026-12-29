<?php

return [
    'required' => 'O campo :attribute é obrigatório.',
    'email' => 'O campo :attribute deve ser um endereço de e-mail válido.',
    'string' => 'O campo :attribute deve ser texto.',
    'integer' => 'O campo :attribute deve ser um número inteiro.',
    'min' => ['numeric' => 'O campo :attribute deve ser pelo menos :min.', 'string' => 'O campo :attribute deve ter pelo menos :min caracteres.', 'array' => 'O campo :attribute deve ter pelo menos :min itens.'],
    'max' => ['numeric' => 'O campo :attribute não pode ser maior que :max.', 'string' => 'O campo :attribute não pode ter mais de :max caracteres.', 'array' => 'O campo :attribute não pode ter mais de :max itens.'],
    'same' => 'Os campos :attribute e :other devem ser iguais.',
];
