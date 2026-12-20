<?php

return [
    'gateways' => [
        'saved' => 'Pasarela de pago guardada correctamente.',
        'deleted' => 'Pasarela de pago eliminada.',
    ],
    'products' => [
        'created' => 'Producto creado correctamente.',
        'updated' => 'Producto actualizado correctamente.',
        'deleted' => 'Producto eliminado.',
    ],
    'orders' => [
        'status_updated' => 'Estado del pedido actualizado.',
    ],
    'coupons' => [
        'created' => 'Cupón creado correctamente.',
        'updated' => 'Cupón actualizado correctamente.',
        'deleted' => 'Cupón eliminado.',
        'invalid' => 'Código de cupón inválido o inactivo.',
        'not_started' => 'Este cupón aún no está vigente.',
        'expired' => 'Este cupón ha expirado.',
        'invalid_scope' => 'Este cupón no se aplica a este tipo de compra o inscripción.',
        'limit_reached' => 'Este cupón alcanzó su límite máximo de usos.',
        'user_limit_reached' => 'Ya alcanzaste el límite de uso para este cupón.',
    ],
    'errors' => [
        'product_unavailable' => 'Uno o más productos seleccionados ya no están disponibles.',
        'insufficient_stock' => 'Stock insuficiente para :product (disponible: :available).',
        'document_required' => 'Se requiere el documento para comprar :product.',
        'document_limit_exceeded' => 'Límite de compra excedido para :product (máximo :limit por documento).',
    ],
];
