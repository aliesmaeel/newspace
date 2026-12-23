<?php

namespace App\Services;

use App\Models\LegalContent;

class LegalContentService
{
    public function get(): LegalContent
    {
        return LegalContent::query()->firstOrCreate(
            ['id' => 1],
            LegalContent::defaults()
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function publicPayload(): array
    {
        $content = $this->get();
        $defaults = LegalContent::defaults();

        $payload = [];
        foreach (array_keys($defaults) as $key) {
            $value = $content->{$key};
            $payload[$key] = ($value === null || $value === '') ? $defaults[$key] : $value;
        }

        $brand = config('brand.name', 'SAKOUR Family Enterprise');
        if (empty($payload['controller_name'])) {
            $payload['controller_name'] = $brand;
        }

        foreach (['privacy_policy_html', 'terms_of_service_html', 'cookie_policy_html'] as $key) {
            $payload[$key] = $this->withIdentity((string) $payload[$key], $payload);
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function withIdentity(string $html, array $payload): string
    {
        $address = trim((string) ($payload['controller_address'] ?? ''));
        $email = trim((string) ($payload['privacy_contact_email'] ?? ''));

        return strtr($html, [
            '{{controller_name}}' => e((string) $payload['controller_name']),
            '{{controller_address}}' => $address !== '' ? nl2br(e($address)) : 'Available on request from the privacy contact.',
            '{{privacy_contact_email}}' => $email !== ''
                ? '<a href="mailto:' . e($email) . '">' . e($email) . '</a>'
                : 'Use the contact form on this website.',
        ]);
    }
}
