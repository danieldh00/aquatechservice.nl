<?php

namespace App\Domains\Seo;

use App\Domains\Settings\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** The API of Anthropic with the key and the model from Instellingen, called as in the Aquatech Hub. */
final readonly class ClaudeApi
{
    private const string URL = 'https://api.anthropic.com/v1/';

    private const string VERSION = '2026-10-21';

    /** Below the minute that nginx waits. */
    private const int TIMEOUT = 50;

    public function __construct(private Settings $settings) {}

    public function isReady(): bool
    {
        return $this->settings->get(Settings::AI_KEY) !== '';
    }

    public function model(): string
    {
        $model = $this->settings->get(Settings::AI_MODEL);

        return array_key_exists($model, AiModels::SELECTABLE) ? $model : AiModels::DEFAULT;
    }

    /**
     * Only asks for the data of the model: that costs nothing and sends no content.
     *
     * @throws AiFailed
     */
    public function test(): void
    {
        try {
            $this->check($this->request()->timeout(15)->get(self::URL.'models/'.rawurlencode($this->model())));
        } catch (ConnectionException) {
            throw new AiFailed('Anthropic is niet bereikbaar. Probeer het later opnieuw.');
        }
    }

    /**
     * @param  list<array<string, mixed>>  $content  Content blocks of the question
     * @param  array<string, mixed>  $schema  JSON schema of the answer
     * @return array<mixed>
     *
     * @throws AiFailed
     */
    public function ask(string $system, array $content, array $schema): array
    {
        try {
            $response = $this->request()->timeout(self::TIMEOUT)->post(self::URL.'messages', [
                'model' => $this->model(),
                'max_tokens' => 8000,
                'output_config' => ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => $schema]],
                'system' => $system,
                'messages' => [['role' => 'user', 'content' => $content]],
            ]);
        } catch (ConnectionException) {
            throw new AiFailed('Anthropic gaf op tijd geen antwoord. Probeer het later opnieuw.');
        }
        $this->check($response);

        $text = '';
        $blocks = $response->json('content');
        foreach (is_array($blocks) ? $blocks : [] as $block) {
            // The other blocks are about the thinking of the model.
            if (is_array($block) && ($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                $text .= $block['text'];
            }
        }
        $answer = json_decode($text, true);
        if ($response->json('stop_reason') !== 'end_turn' || ! is_array($answer)) {
            throw new AiFailed('De AI gaf geen bruikbaar voorstel. Probeer het opnieuw.');
        }

        return $answer;
    }

    /** @throws AiFailed */
    private function request(): PendingRequest
    {
        $key = $this->settings->get(Settings::AI_KEY);
        if ($key === '') {
            throw new AiFailed('Er is nog geen API-sleutel ingevuld.');
        }

        return Http::withHeaders(['x-api-key' => $key, 'anthropic-version' => self::VERSION])
            ->acceptJson()->asJson()->connectTimeout(5)->withoutRedirecting();
    }

    /** @throws AiFailed */
    private function check(Response $response): void
    {
        if ($response->successful()) {
            return;
        }
        $status = $response->status();
        // The type only: the message can hold a part of the content.
        Log::warning('The API of Anthropic refused a request.', ['status' => $status, 'type' => $response->json('error.type')]);

        throw new AiFailed(match (true) {
            $status === 401 => 'Anthropic weigert de API-sleutel. Controleer hem onder Instellingen, AI-voorstellen.',
            $status === 402 => 'Het tegoed bij Anthropic is op.',
            $status === 403 => 'Deze API-sleutel mag dit niet.',
            $status === 404 => 'Het gekozen model is met deze sleutel niet beschikbaar. Kies onder Instellingen een ander model.',
            $status === 429 => 'Anthropic neemt nu even geen verzoeken aan. Probeer het over een paar minuten opnieuw.',
            default => "Anthropic gaf een fout ({$status}). Probeer het later opnieuw.",
        });
    }
}
