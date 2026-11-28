<?php

it('ferme la documentation de l’API hors du développement local', function () {
    // Environnement « testing », comme en recette ou en production : fermée.
    $this->get('/docs/api')->assertForbidden();
    $this->get('/docs/api.json')->assertForbidden();
});
