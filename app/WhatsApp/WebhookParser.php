<?php

namespace App\WhatsApp;

/**
 * Convierte el JSON del webhook de Meta en mensajes entrantes y actualizaciones de estado.
 * Referencia: entry[].changes[].value.{contacts, messages, statuses}.
 */
class WebhookParser
{
    /** @return array<int,array{wa_id:string,profile_name:?string,wa_message_id:string,type:string,body:?string,payload:array}> */
    public function messages(array $payload): array
    {
        $out = [];

        foreach ($this->values($payload) as $value) {
            $names = [];
            foreach ($value['contacts'] ?? [] as $contact) {
                $names[$contact['wa_id'] ?? ''] = $contact['profile']['name'] ?? null;
            }

            foreach ($value['messages'] ?? [] as $msg) {
                if (! isset($msg['from'], $msg['id'])) {
                    continue;
                }
                [$type, $body] = $this->typeAndBody($msg);
                $out[] = [
                    'wa_id' => (string) $msg['from'],
                    'profile_name' => $names[$msg['from']] ?? null,
                    'wa_message_id' => (string) $msg['id'],
                    'type' => $type,
                    'body' => $body,
                    'payload' => $msg,
                ];
            }
        }

        return $out;
    }

    /** @return array<int,array{wa_message_id:string,status:string,errors:?array}> */
    public function statuses(array $payload): array
    {
        $out = [];
        foreach ($this->values($payload) as $value) {
            foreach ($value['statuses'] ?? [] as $status) {
                if (isset($status['id'], $status['status'])) {
                    $out[] = ['wa_message_id' => (string) $status['id'], 'status' => (string) $status['status'], 'errors' => $status['errors'] ?? null];
                }
            }
        }

        return $out;
    }

    private function values(array $payload): array
    {
        $values = [];
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                if (($change['field'] ?? 'messages') === 'messages' && isset($change['value'])) {
                    $values[] = $change['value'];
                }
            }
        }

        return $values;
    }

    /** @return array{0:string,1:?string} */
    private function typeAndBody(array $msg): array
    {
        return match ($msg['type'] ?? null) {
            'text' => ['text', $msg['text']['body'] ?? ''],
            'interactive' => match ($msg['interactive']['type'] ?? null) {
                'button_reply' => ['button_reply', $msg['interactive']['button_reply']['title'] ?? null],
                'list_reply' => ['list_reply', $msg['interactive']['list_reply']['title'] ?? null],
                default => ['unsupported', null],
            },
            'button' => ['button_reply', $msg['button']['text'] ?? null], // respuesta rápida de plantilla
            default => ['unsupported', null],
        };
    }
}
