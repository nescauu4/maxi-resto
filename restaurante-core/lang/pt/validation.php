<?php

return [
    'required' => 'O campo :attribute é obrigatório.', 'present' => 'O campo :attribute deve estar presente.',
    'string' => 'O campo :attribute deve ser texto.', 'array' => 'O campo :attribute deve ser uma lista.',
    'confirmed' => 'A confirmação de :attribute não coincide.', 'current_password' => 'A palavra-passe atual está incorreta.',
    'min' => ['string' => 'O campo :attribute deve ter pelo menos :min caracteres.', 'numeric' => 'O campo :attribute deve ser pelo menos :min.'],
    'max' => ['string' => 'O campo :attribute não pode exceder :max caracteres.', 'numeric' => 'O campo :attribute não pode exceder :max.'],
    'unique' => 'O valor de :attribute já está em utilização.',
    'exists' => 'O registo selecionado para :attribute não é válido.',
    'integer' => 'O campo :attribute deve ser um número inteiro.',
    'regex' => 'O formato de :attribute não é válido.',
    'date_format' => 'O campo :attribute deve ter o formato :format.',
    'after_or_equal' => 'O campo :attribute deve ser igual ou posterior a :date.',
    'boolean' => 'O campo :attribute deve ser sim ou não.', 'in' => 'O valor de :attribute é inválido.',
    'distinct' => 'O campo :attribute contém valores repetidos.',
    'attributes' => ['username' => 'utilizador', 'password' => 'palavra-passe', 'current_password' => 'palavra-passe atual', 'reason' => 'motivo', 'roles' => 'perfis', 'permissions' => 'permissões', 'name' => 'nome', 'code' => 'código', 'capacity' => 'lugares', 'hall_id' => 'salão', 'version' => 'versão', 'active' => 'estado', 'currency' => 'moeda', 'timezone' => 'fuso horário', 'from' => 'data inicial', 'to' => 'data final'],
];
