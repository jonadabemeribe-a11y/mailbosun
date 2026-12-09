<?php

namespace App\Guard\Agent;

use Anthropic\Client;
use Anthropic\Lib\Tools\BetaRunnableTool;
use App\Guard\Settings;
use RuntimeException;

/**
 * Claude through the official Anthropic SDK's tool runner: it calls the API, runs the tools Claude asks
 * for, and sends the results back until Claude is done. Thinking is adaptive; if Claude declines for a
 * policy reason, the API retries on its default fallback model.
 */
class ClaudeAgentModel implements AgentModel
{
    public const MAX_TOOL_ROUNDS = 30;

    public function __construct(private Settings $settings) {}

    public function investigate(string $system, string $task, array $tools): array
    {
        $key = (string) $this->settings->get('anthropic_api_key');
        if ($key === '') {
            throw new RuntimeException('No Claude API key saved in Settings.');
        }

        $client = new Client(apiKey: $key);
        $runner = $client->beta->messages->toolRunner(
            maxTokens: 16000,
            messages: [['role' => 'user', 'content' => $task]],
            model: (string) ($this->settings->get('agent_model') ?: 'claude-opus-5-5'),
            tools: array_map(fn (array $tool) => new BetaRunnableTool(
                definition: ['name' => $tool['name'], 'description' => $tool['description'], 'input_schema' => $tool['input_schema']],
                run: $tool['run'],
            ), $tools),
            maxIterations: self::MAX_TOOL_ROUNDS,
            extraParams: [
                'system' => $system,
                'thinking' => ['type' => 'adaptive'],
                'outputConfig' => ['effort' => 'high'],
                // The system prompt and tools are the same every run, so they are cached.
                'cacheControl' => ['type' => 'ephemeral'],
                'betas' => ['server-side-fallback-2026-07-01'],
                'fallbacks' => 'default',
            ],
        );

        $summary = '';
        $input = $output = 0;
        foreach ($runner as $message) {
            $input += (int) $message->usage->inputTokens + (int) ($message->usage->cacheReadInputTokens ?? 0) + (int) ($message->usage->cacheCreationInputTokens ?? 0);
            $output += (int) $message->usage->outputTokens;
            if ($message->stopReason === 'refusal') {
                throw new RuntimeException('Claude declined this investigation.');
            }
            $text = collect($message->content)->filter(fn ($block) => $block->type === 'text')->map(fn ($block) => $block->text)->implode("\n");
            if (trim($text) !== '') {
                $summary = $text;
            }
        }

        return ['summary' => trim($summary), 'input_tokens' => $input, 'output_tokens' => $output];
    }
}
