<?php

declare(strict_types=1);

namespace App\Modules\Automation\Domain;

/**
 * Catálogo de variables insertables por contexto del editor. Solo claves: los valores
 * reales los resuelve cada módulo al enviar; aquí no hay ningún valor de negocio.
 */
final class RichTextVariableCatalog
{
    public const CONTEXTS = [
        'legal_document', 'contract_template', 'contract_clause', 'notification', 'canned_reply',
        'ticket_reply', 'form_confirmation', 'product_description', 'service_type_description',
        'complaint_response', 'kb_article',
    ];

    private const COMMON = ['brand.name', 'today'];

    private const BY_CONTEXT = [
        'legal_document' => [],
        'contract_template' => ['customer.name', 'customer.code', 'contract.number', 'service.label', 'service.expires_at'],
        'contract_clause' => ['customer.name', 'contract.number', 'service.label'],
        'notification' => ['customer.name', 'customer.code', 'service.label', 'service.expires_at', 'invoice.number', 'invoice.total', 'invoice.pay_url'],
        'canned_reply' => ['customer.name', 'ticket.number', 'ticket.subject', 'agent.name', 'brand.support_email'],
        'ticket_reply' => ['customer.name', 'ticket.number', 'ticket.subject', 'agent.name', 'brand.support_email'],
        'form_confirmation' => ['form.name', 'brand.support_email'],
        'product_description' => ['product.name'],
        'service_type_description' => ['service_type.name'],
        'complaint_response' => ['complaint.code', 'complaint.consumer_name', 'complaint.deadline', 'brand.support_email'],
        'kb_article' => [],
    ];

    /** @return list<array{key: string, label: string, example: string}> */
    public static function for(string $context): array
    {
        $keys = array_values(array_unique([...self::BY_CONTEXT[$context] ?? [], ...self::COMMON]));

        return array_map(static function (string $key): array {
            $label = (string) __('automation.variables.'.$key);

            return ['key' => $key, 'label' => $label, 'example' => '['.$label.']'];
        }, $keys);
    }
}
