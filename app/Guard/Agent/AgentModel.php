<?php

namespace App\Guard\Agent;

/** The language model behind the agent. Claude in production; a scripted fake in tests. */
interface AgentModel
{
    /**
     * Lets the model work through the tools until it is done.
     *
     * @param  list<array{name: string, description: string, input_schema: array<string, mixed>, run: callable(array<string, mixed>): string}>  $tools
     * @return array{summary: string, input_tokens: int, output_tokens: int}
     */
    public function investigate(string $system, string $task, array $tools): array;
}
