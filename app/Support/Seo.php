<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * O que aparece quando se partilha um link (WhatsApp, Facebook) e no Google:
 * descrição, imagem e se a página deve ser indexada. Cada página põe o seu; o resto usa o normal.
 */
class Seo
{
    public const DEFAULT_DESCRIPTION = 'Marque cabeleireiro, barbearia, restaurante, quartos e muito mais em Angola. Sem chamadas e sem esperar.';

    public static function set(?string $description = null, ?string $image = null, string $type = 'website', bool $index = true, ?string $title = null, ?array $schema = null): void
    {
        request()->attributes->set('seo', [
            'description' => $description ? Str::limit(trim(preg_replace('/\s+/', ' ', $description)), 180) : null,
            'image' => $image,
            'type' => $type,
            'index' => $index,
            'title' => $title,
            'schema' => $schema,
        ]);
    }

    /** Título da pré-visualização, se a página quiser um diferente do da aba. */
    public static function title(): ?string
    {
        return self::data()['title'] ?? null;
    }

    /** Dados estruturados (schema.org) para o Google mostrar estrelas, morada e telefone. */
    public static function schema(): ?array
    {
        return self::data()['schema'] ?? null;
    }

    public static function description(): string
    {
        return self::data()['description'] ?? self::DEFAULT_DESCRIPTION;
    }

    /** Sempre com o endereço completo (o WhatsApp não aceita caminhos relativos). */
    public static function image(): string
    {
        return url(self::data()['image'] ?? '/og.png');
    }

    public static function type(): string
    {
        return self::data()['type'] ?? 'website';
    }

    /** Páginas privadas (painel, conta, marcação por link) não vão para o Google. */
    public static function indexable(): bool
    {
        return (self::data()['index'] ?? true) && ! request()->is(
            'dashboard', 'conta*', 'definicoes*', 'admin*', 'marcacao/*', 'fila/*', 'sinal/*', 'notificacoes*', 'login', 'register',
            'forgot-password', 'reset-password/*', 'verify-email*', 'confirm-password', 'offline', 'negocio*',
        );
    }

    private static function data(): array
    {
        return request()->attributes->get('seo', []);
    }
}
