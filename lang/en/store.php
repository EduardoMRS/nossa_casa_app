<?php

return [
    'gateways' => [
        'saved' => 'Payment gateway saved successfully.',
        'deleted' => 'Payment gateway removed.',
    ],
    'products' => [
        'created' => 'Product created successfully.',
        'updated' => 'Product updated successfully.',
        'deleted' => 'Product removed.',
    ],
    'orders' => [
        'status_updated' => 'Order status updated.',
    ],
    'coupons' => [
        'created' => 'Coupon created successfully.',
        'updated' => 'Coupon updated successfully.',
        'deleted' => 'Coupon removed.',
        'invalid' => 'Invalid or inactive coupon code.',
        'not_started' => 'This coupon is not valid yet.',
        'expired' => 'This coupon has expired.',
        'invalid_scope' => 'This coupon cannot be applied to this purchase type.',
        'limit_reached' => 'This coupon has reached its maximum usage limit.',
        'user_limit_reached' => 'You have already reached the usage limit for this coupon.',
    ],
    'errors' => [
        'product_unavailable' => 'One or more selected products are no longer available.',
        'insufficient_stock' => 'Insufficient stock for :product (available: :available).',
        'document_required' => 'Document number is required to purchase :product.',
        'document_limit_exceeded' => 'Purchase limit reached for :product (maximum :limit per document).',
    ],
];
