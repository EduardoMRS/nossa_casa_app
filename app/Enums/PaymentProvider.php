<?php

namespace App\Enums;

enum PaymentProvider: string
{
    case STRIPE = 'stripe';
    case PAYPAL = 'paypal';
    case ASAAS = 'asaas';
    case PAGSEGURO = 'pagseguro';
}
