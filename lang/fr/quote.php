<?php

// French, for buyers in the WhatsApp bot (ADR 0023): the message with a price (ADR 0035). What is missing here is said in English.
return [
    'payment' => [
        'lc' => 'Lettre de crédit (L/C)',
        'tt_advance' => 'Virement à l’avance (TT)',
        'cad' => 'Paiement contre documents (CAD)',
    ],
    // Fields in braces are filled in; a line whose fields are all empty is left out.
    'offer' => "*Offre de prix*\nNuméro : {offer}\n\nBonjour {name},\nmerci pour votre demande. Voici notre offre :\n\nProduit : {product}\nQuantité : {quantity}\nEmballage : {packing}\n*Prix par tonne : {price}*\nTotal : {total}\nConditions de livraison : {incoterm} {place}\nPaiement : {payment}\nValable jusqu’au : {valid_until}\n\n{note}\n\nPour accepter ou poser une question, touchez le bouton ci-dessous.",
];
