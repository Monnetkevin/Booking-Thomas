<?php

use App\Rules\PersonName;
use Illuminate\Support\Facades\Validator;

it('accepte les noms usuels, accents, traits d’union et apostrophes compris', function (string $name) {
    expect(Validator::make(['name' => $name], ['name' => [PersonName::RULE]])->passes())->toBeTrue();
})->with(['Camille Martin', 'Zoé L’Hôte-Dupré', "O'Connor", 'José María', 'Łukasz Żółć', '王小明', "محمد\u{200C}رضا", "Famille \u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}"]);

it('refuse les chevrons et les caractères de contrôle', function (string $name) {
    expect(Validator::make(['name' => $name], ['name' => [PersonName::RULE]])->fails())->toBeTrue();
})->with([
    'chevrons' => '<b>Camille</b>',
    'retour à la ligne' => "Camille\nBcc: x@example.com",
    'caractère nul' => "Camille\0",
    'tabulation' => "Camille\tMartin",
    'DEL' => "Camille\x7F",
    'inversion de sens' => "Camille\u{202E}elbat",
    'largeur nulle' => "Cam\u{200B}ille",
    'isolat de sens' => "Camille\u{2067}",
    'BOM' => "\u{FEFF}Camille",
]);
