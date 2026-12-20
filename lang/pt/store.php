<?php

return [
    'gateways' => [
        'saved' => 'Gateway de pagamento salvo com sucesso.',
        'deleted' => 'Gateway de pagamento removido.',
    ],
    'products' => [
        'created' => 'Produto cadastrado com sucesso.',
        'updated' => 'Produto atualizado com sucesso.',
        'deleted' => 'Produto removido.',
    ],
    'orders' => [
        'status_updated' => 'Status do pedido atualizado.',
    ],
    'coupons' => [
        'created' => 'Cupom criado com sucesso.',
        'updated' => 'Cupom atualizado com sucesso.',
        'deleted' => 'Cupom removido.',
        'invalid' => 'Cupom inválido ou inativo.',
        'not_started' => 'Este cupom ainda não está vigente.',
        'expired' => 'Este cupom expirou.',
        'invalid_scope' => 'Este cupom não se aplica a este tipo de compra/inscrição.',
        'limit_reached' => 'Este cupom atingiu o limite máximo de utilizações.',
        'user_limit_reached' => 'Você já atingiu o limite de uso permitido para este cupom.',
    ],
    'errors' => [
        'product_unavailable' => 'Um ou mais produtos selecionados não estão mais disponíveis.',
        'insufficient_stock' => 'Estoque insuficiente para :product (disponível: :available).',
        'document_required' => 'Informe o documento (CPF) para comprar :product.',
        'document_limit_exceeded' => 'Limite de compra excedido para :product (máximo de :limit por documento).',
    ],
];
