<?php

// Only the rules this site uses.
return [
    'between' => ['numeric' => ':Attribute moet tussen :min en :max liggen.'],
    'boolean' => ':Attribute moet ja of nee zijn.',
    'confirmed' => 'De herhaling van :attribute is niet gelijk.',
    'current_password' => 'Dit is niet je huidige wachtwoord.',
    'email' => ':Attribute moet een geldig e-mailadres zijn.',
    'file' => ':Attribute moet een bestand zijn.',
    'image' => ':Attribute moet een afbeelding zijn.',
    'in' => 'De keuze bij :attribute bestaat niet.',
    'integer' => ':Attribute moet een heel getal zijn.',
    'max' => [
        'file' => ':Attribute mag niet groter zijn dan :max kB.',
        'string' => ':Attribute mag niet langer zijn dan :max tekens.',
    ],
    'mimes' => ':Attribute moet een bestand zijn van het type :values.',
    'min' => ['string' => ':Attribute moet minstens :min tekens lang zijn.'],
    'not_in' => 'Deze waarde kan niet bij :attribute.',
    'regex' => ':Attribute heeft tekens die niet kunnen.',
    'required' => ':Attribute is verplicht.',
    'string' => ':Attribute moet tekst zijn.',
    'unique' => ':Attribute is al in gebruik.',
    'uuid' => ':Attribute moet een ID zijn, zoals 00000000-0000-0000-0000-000000000000.',
    'uploaded' => ':Attribute is niet goed aangekomen, mogelijk is het bestand te groot.',

    'attributes' => [
        'name' => 'naam',
        'email' => 'e-mailadres',
        'password' => 'wachtwoord',
        'current_password' => 'huidig wachtwoord',
        'own_password' => 'je eigen wachtwoord',
    ],
];
