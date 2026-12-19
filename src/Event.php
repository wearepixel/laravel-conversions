<?php

declare(strict_types=1);

namespace Wearepixel\Conversions;

enum Event: string
{
    case Purchase = 'purchase';
    case Lead = 'lead';
    case AddToCart = 'add_to_cart';
    case InitiateCheckout = 'initiate_checkout';
    case AddPaymentInfo = 'add_payment_info';
    case CompleteRegistration = 'complete_registration';
    case ViewContent = 'view_content';
    case Search = 'search';
    case Subscribe = 'subscribe';
    case Contact = 'contact';
    case Schedule = 'schedule';
}
