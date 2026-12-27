<?php

/**
 * This file is part of Milpa Agent — governed agent sessions for the Milpa PHP framework.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/agent
 */

declare(strict_types=1);

namespace Milpa\Agent;

use Milpa\EventStore\EventStoreInterface;

/**
 * El hecho común que necesita quien está depurando — antes de que ninguna superficie lo pinte.
 *
 * ── EL PUESTO, Y POR QUÉ NO ES UN TERCER USUARIO ────────────────────────────────────────────────
 *
 * Hay dos usuarios —el humano y el agente— y un PUESTO TRANSVERSAL que a veces ocupa uno y a veces
 * el otro. Lo que define al puesto no es quién lo llena sino que necesita **las dos vistas a la vez**:
 * lo que el sistema mostró y lo que de verdad ocurrió.
 *
 * Por eso esto no es una tercera verdad. Es UNA fuente, y las proyecciones —la de máquina y la de
 * humano— son trámites encima. Dos implementaciones podrían discrepar; una fuente no.
 *
 * ── LA PROPIEDAD QUE GOBIERNA CADA LÍNEA ────────────────────────────────────────────────────────
 *
 * **Ninguna vista puede saber más que el canal del que deriva.** Cuando el stream calló, esto dice
 * que calló. No va a preguntarle al registro de herramientas cuántas existen para restar, no
 * reconstruye desde el código lo que «debería» haber viajado, no rellena un hueco con una suposición
 * razonable.
 *
 * *No es una precaución: es el nombre correcto de un defecto ya medido.* `agent:catalogue` se
 * anunciaba como la vista del agente y reconstruía desde el código; enseñó 22 de 28 herramientas
 * durante meses, y la que mentía era exactamente la vista que no leía el canal.
 *
 * ── Y POR ESO LAS SIETE SIEMPRE ESTÁN ───────────────────────────────────────────────────────────
 *
 * Las siete preguntas aparecen siempre, contestadas o no. Un hueco declarado se puede auditar; un
 * hueco callado se lee como un cero, y **una vista parcial que no declara ser parcial es más
 * peligrosa que una vista pequeña**: deja depurando el mundo equivocado con confianza.
 */
final class SessionObservation
{
    /** Las siete, en el orden en que se decidieron. */
    private const PREGUNTAS = [
        'tools_offered' => '¿Qué herramientas vio realmente?',
        'context_received' => '¿Qué contexto recibió?',
        'omitted' => '¿Qué fue omitido?',
        'called' => '¿Qué llamó?',
        'returned' => '¿Qué resultado regresó?',
        'gate' => '¿Qué gate intervino?',
        'between_turns' => '¿Qué cambió entre turnos?',
    ];

    /**
     * @param array<string, array{question: string, answered: bool, value?: mixed, because?: string}> $answers
     * @param list<string>                                                                            $cannotSay
     */
    private function __construct(
        public readonly string $session,
        public readonly bool $exists,
        public readonly array $answers,
        public readonly array $cannotSay,
    ) {
    }

    /** Lee la observación de una sesión desde su stream, y de ningún otro lado. */
    public static function of(EventStoreInterface $events, string $session): self
    {
        $eventos = $events->replay(SessionStore::PREFIX . $session);

        if ($eventos === []) {
            // NO ES UNA OBSERVACIÓN VACÍA. Una sesión que no existe y una sesión que no hizo nada se
            // ven igual si las dos devuelven ceros, y mandan a lugares opuestos: a revisar el
            // identificador, o a revisar la app.
            return new self($session, false, self::sinContestar(), array_keys(self::PREGUNTAS));
        }

        $facts = self::collectStreamFacts($eventos);
        $answers = self::buildAnswers($facts);

        $mudas = [];
        foreach ($answers as $clave => $r) {
            if ($r['answered'] === false) {
                $mudas[] = $clave;
            }
        }

        return new self($session, true, $answers, $mudas);
    }

    /**
     * @param list<\Milpa\EventStore\Event> $eventos
     *
     * @return array{
     *     systems: array<string, string>,
     *     entradas: list<array<string, mixed>>,
     *     retiros: list<array{seq: int, tool: string, code: string, message: string}>,
     *     llamadas: list<array{seq: int, tool: string, arguments: array<mixed>, ok: bool, mutating: bool, awaitingConfirmation: ?bool, result: string, chars: int, resultChars: ?int, truncated: ?bool}>,
     *     compuertas: list<array{seq: int, id: string, reason: ?string, question: string}>,
     *     turnos: list<array{seq: int, role: string, chars: int}>
     * }
     */
    private static function collectStreamFacts(array $eventos): array
    {
        $entradas = [];
        $llamadas = [];
        $compuertas = [];
        $turnos = [];
        $retiros = [];
        /** @var array<string, string> $systems el texto de cada `system` declarado en esta sesión */
        $systems = [];

        foreach ($eventos as $e) {
            $p = (array) $e->payload;

            switch (SessionEvent::tryFrom($e->type)) {
                // EL TEXTO DEL `system`, LEÍDO DE ESTA SESIÓN Y DE NINGUNA OTRA (decisions/0035).
                case SessionEvent::SystemSet:
                    $systems[(string) ($p['ref'] ?? '')] = (string) ($p['system'] ?? '');

                    break;

                case SessionEvent::ModelCalled:
                    $entradas[] = ['seq' => $e->seq] + $p;

                    break;

                    // LA OMISIÓN LA DECLARA QUIEN RETIRA, en el momento de retirar y con un código estable.
                case SessionEvent::OptionRemoved:
                    $retiros[] = self::withdrawalRecord($e->seq, $p);

                    break;

                case SessionEvent::ToolCalled:
                    $llamadas[] = self::toolCallRecord($e->seq, $p);

                    break;

                case SessionEvent::QuestionAsked:
                    $compuertas[] = self::gateRecord($e->seq, $p);

                    break;

                case SessionEvent::Turn:
                    $turnos[] = [
                        'seq' => $e->seq,
                        'role' => (string) ($p['role'] ?? '?'),
                        'chars' => mb_strlen((string) ($p['content'] ?? '')),
                    ];

                    break;

                default:
                    break;
            }
        }

        return [
            'systems' => $systems,
            'entradas' => $entradas,
            'retiros' => $retiros,
            'llamadas' => $llamadas,
            'compuertas' => $compuertas,
            'turnos' => $turnos,
        ];
    }

    /**
     * @param array<string, mixed> $p
     *
     * @return array{seq: int, tool: string, code: string, message: string}
     */
    private static function withdrawalRecord(int $seq, array $p): array
    {
        $reason = \is_array($p['reason'] ?? null) ? $p['reason'] : [];

        return [
            'seq' => $seq,
            'tool' => (string) ($p['option'] ?? '?'),
            'code' => (string) ($reason['code'] ?? '?'),
            'message' => (string) ($reason['message'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $p
     *
     * @return array{seq: int, tool: string, arguments: array<mixed>, ok: bool, mutating: bool, awaitingConfirmation: ?bool, result: string, chars: int, resultChars: ?int, truncated: ?bool}
     */
    private static function toolCallRecord(int $seq, array $p): array
    {
        $guardado = (string) ($p['result'] ?? '');
        // Lo que midió de verdad SÓLO si alguien lo declaró. No se deduce de la cadena
        // guardada: una cadena cortada y una completa del mismo largo son idénticas.
        $medida = \is_int($p['resultChars'] ?? null) ? $p['resultChars'] : null;

        return [
            'seq' => $seq,
            'tool' => (string) ($p['tool'] ?? '?'),
            'arguments' => (array) ($p['arguments'] ?? []),
            'ok' => ($p['ok'] ?? true) === true,
            'mutating' => ($p['mutating'] ?? false) === true,
            // Pedir no es haber hecho: se lee sólo si alguien lo declaró.
            'awaitingConfirmation' => \is_bool($p['awaitingConfirmation'] ?? null) ? $p['awaitingConfirmation'] : null,
            'result' => $guardado,
            'chars' => mb_strlen($guardado),
            'resultChars' => $medida,
            'truncated' => $medida === null ? null : $medida > mb_strlen($guardado),
        ];
    }

    /**
     * @param array<string, mixed> $p
     *
     * @return array{seq: int, id: string, reason: ?string, question: string}
     */
    private static function gateRecord(int $seq, array $p): array
    {
        return [
            'seq' => $seq,
            'id' => (string) ($p['id'] ?? '?'),
            'reason' => \is_string($p['reason'] ?? null) ? $p['reason'] : null,
            'question' => (string) ($p['question'] ?? ''),
        ];
    }

    /**
     * @param array{
     *     systems: array<string, string>,
     *     entradas: list<array<string, mixed>>,
     *     retiros: list<array{seq: int, tool: string, code: string, message: string}>,
     *     llamadas: list<array{seq: int, tool: string, arguments: array<mixed>, ok: bool, mutating: bool, awaitingConfirmation: ?bool, result: string, chars: int, resultChars: ?int, truncated: ?bool}>,
     *     compuertas: list<array{seq: int, id: string, reason: ?string, question: string}>,
     *     turnos: list<array{seq: int, role: string, chars: int}>
     * } $facts
     *
     * @return array<string, array{question: string, answered: bool, value?: mixed, because?: string}>
     */
    private static function buildAnswers(array $facts): array
    {
        $entradas = $facts['entradas'];
        $ultima = $entradas === [] ? null : $entradas[array_key_last($entradas)];

        return [
            'tools_offered' => self::respuesta(
                'tools_offered',
                $ultima !== null && ($ultima['toolsUnknown'] ?? false) !== true,
                static fn (): array => (array) ($ultima['tools'] ?? []),
                $ultima === null
                    ? 'nadie grabó lo que se le ofreció a este agente — la entrada no está observada en esta corrida'
                    : 'viajaron herramientas y el observador no supo nombrarlas',
            ),
            'context_received' => self::respuesta(
                'context_received',
                $ultima !== null,
                static fn (): array => self::contextReceivedValue($ultima ?? [], $facts['systems'], \count($entradas)),
                'nadie grabó lo que se le mandó al modelo en esta sesión',
            ),
            // NUNCA SE CALCULA: se LEE de las declaraciones y se cruza contra lo que viajó.
            'omitted' => self::respuesta(
                'omitted',
                true,
                static fn (): array => self::loRetenido(
                    $facts['retiros'],
                    array_values(array_filter((array) ($ultima['tools'] ?? []), 'is_string')),
                ),
                '',
            ),
            // ── LAS CUATRO DE SALIDA SIEMPRE ESTAN CONTESTADAS, Y UNA LISTA VACIA ES LA RESPUESTA ──
            'called' => self::respuesta('called', true, static fn (): array => $facts['llamadas'], ''),
            'returned' => self::respuesta('returned', true, static fn (): array => self::returnedSummary($facts['llamadas']), ''),
            'gate' => self::respuesta('gate', true, static fn (): array => $facts['compuertas'], ''),
            'between_turns' => self::respuesta('between_turns', true, static fn (): array => $facts['turnos'], ''),
        ];
    }

    /**
     * @param array<string, mixed>  $ultima
     * @param array<string, string> $systems
     *
     * @return array<string, mixed>
     */
    private static function contextReceivedValue(array $ultima, array $systems, int $calls): array
    {
        return [
            'model' => $ultima['model'] ?? '?',
            'endpoint' => $ultima['endpoint'] ?? '?',
            // LA REFERENCIA SE RESUELVE; EL CAMPO VIEJO SE LEE (decisions/0039).
            'system' => $systems[(string) ($ultima['system_ref'] ?? '')] ?? ($ultima['system'] ?? null),
            'messages' => (array) ($ultima['messages'] ?? []),
            'calls' => $calls,
        ];
    }

    /**
     * @param list<array{seq: int, tool: string, arguments: array<mixed>, ok: bool, mutating: bool, awaitingConfirmation: ?bool, result: string, chars: int, resultChars: ?int, truncated: ?bool}> $llamadas
     *
     * @return list<array{tool: string, ok: bool, result: string, chars: int, resultChars: ?int, truncated: ?bool}>
     */
    private static function returnedSummary(array $llamadas): array
    {
        return array_map(
            // LAS DOS LONGITUDES VIAJAN CON LA RESPUESTA.
            static fn (array $l): array => [
                'tool' => $l['tool'],
                'ok' => $l['ok'],
                'result' => $l['result'],
                'chars' => $l['chars'],
                'resultChars' => $l['resultChars'],
                'truncated' => $l['truncated'],
            ],
            $llamadas,
        );
    }

    /**
     * Lo declarado, cruzado contra lo que viajó.
     *
     * ── POR QUÉ NO BASTA CON LEER LOS RETIROS ───────────────────────────────────────────────────
     *
     * Existe un modo `record-only` que **graba el retiro y sigue ofreciendo la herramienta**. Contra
     * él, «todo `option_removed` es una omisión» afirmaría que se retuvo algo que sí viajó — la
     * misma vista mintiendo al revés. Así que las dos formas se nombran aparte y ninguna se supone.
     *
     * Lo que esto NO puede decir: si alguien retiró sin declarar. Esa frontera se hereda del canal,
     * no la introduce esta función, y por eso la respuesta es «lo declarado» y no «lo ocurrido».
     *
     * @param list<array{seq: int, tool: string, code: string, message: string}> $retiros
     * @param list<string>                                                       $viajaron
     *
     * @return array{withdrawn: list<array<string, mixed>>, recordedButStillOffered: list<array<string, mixed>>}
     */
    private static function loRetenido(array $retiros, array $viajaron): array
    {
        $retenidas = [];
        $anotadas = [];

        foreach ($retiros as $r) {
            if (\in_array($r['tool'], $viajaron, true)) {
                $anotadas[] = $r;

                continue;
            }
            $retenidas[] = $r;
        }

        return [
            'withdrawn' => $retenidas,
            'recordedButStillOffered' => $anotadas,
            // DE DÓNDE SALIÓ, y no es decoración. Contestadas las siete, ninguna otra parte de la
            // superficie carga el límite de esta respuesta: son los retiros DECLARADOS, y quien
            // retire sin declarar es invisible aquí. Nombrar la fuente ES decir el alcance, en una
            // llave en vez de un párrafo que nadie lee dos veces.
            'readFrom' => 'session.option_removed',
        ];
    }

    /**
     * @param callable(): mixed $valor
     *
     * @return array{question: string, answered: bool, value?: mixed, because?: string}
     */
    private static function respuesta(string $clave, bool $contestada, callable $valor, string $porque): array
    {
        return $contestada
            ? ['question' => self::PREGUNTAS[$clave], 'answered' => true, 'value' => $valor()]
            : ['question' => self::PREGUNTAS[$clave], 'answered' => false, 'because' => $porque];
    }

    /** @return array<string, array{question: string, answered: bool, because: string}> */
    private static function sinContestar(): array
    {
        $vacias = [];
        foreach (self::PREGUNTAS as $clave => $pregunta) {
            $vacias[$clave] = ['question' => $pregunta, 'answered' => false, 'because' => 'esa sesión no existe en este stream'];
        }

        return $vacias;
    }

    /**
     * La proyección de máquina: los mismos hechos, sin una palabra más.
     *
     * Si algún día enseñara algo que la humana no, habría dos verdades otra vez — y el puesto existe
     * precisamente para no tener que reconciliarlas.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'session' => $this->session,
            'exists' => $this->exists,
            'answers' => $this->answers,
            'cannotSay' => $this->cannotSay,
        ];
    }
}
