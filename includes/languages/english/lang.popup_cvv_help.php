<?php
$define = [
    'HEADING_CVV' => 'What is CVV?',
    'TEXT_CVV_HELP1' => 'Visa, Mastercard, Discover 3 Digit Card Verification Number<br><br>
                    For your safety and security, we require that you enter your card\'s verification number.<br><br>
                    The verification number is a 3-digit number printed on the back of your card.
                    It appears after and to the right of your card number.<br>' .
        zen_image(DIR_WS_TEMPLATE_ICONS . 'cvv2visa.gif', 'Back of a card, with the 3-digit number beside the signature'),
    'TEXT_CVV_HELP2' => 'American Express 4 Digit Card Verification Number<br><br>
                    For your safety and security, we require that you enter your card\'s verification number.<br><br>
                    The American Express verification number is a 4-digit number printed on the front of your card.
                    It appears after and to the right of your card number.<br>' .
        zen_image(DIR_WS_TEMPLATE_ICONS . 'cvv2amex.gif', 'Front of an American Express card, with the 4-digit number above the card number'),
    'TEXT_CLOSE_CVV_WINDOW' => 'Close Window [x]',
];

return $define;
