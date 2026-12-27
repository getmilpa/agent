<?php

/**
 * This file is part of Milpa Agent — the session substrate of the Milpa PHP framework.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/agent
 */

declare(strict_types=1);

namespace Milpa\Agent;

use Milpa\EventStore\Event;

/**
 * Traduce un evento de sesión a lo que una superficie necesita para pintarlo. **Nada más.**
 *
 * ── LA PROPIEDAD QUE NO PUEDE PERDER ────────────────────────────────────────────────────────────
 *
 * **No tiene estado.** Recibe un evento y devuelve lo que ese evento significa; no acumula, no
 * recuerda, no consulta. Lo que se ve es el *fold* del stream, y quien quiera el estado completo
 * llama a {@see SessionStore::load()} — que es el mismo fold que usa todo lo demás.
 *
 * En el momento en que este proyector guardara su propia copia del estado de una tarjeta, habría dos
 * sitios que contestan «en qué va esto» y divergirían; la única pregunta es cuándo. Es la misma regla
 * que Q-P19-B dejó escrita para la caducidad y que ADR-0037 dejó escrita para la cardinalidad.
 *
 * ── POR QUÉ NO PUBLICA NADA ─────────────────────────────────────────────────────────────────────
 *
 * Porque publicar es del host: `milpa/mercure` empuja, `milpa/live-web` sirve, y este paquete no
 * depende de ninguno. Un proyector que además publicara obligaría a que cualquiera que quiera leer un
 * stream se traiga un hub de eventos.
 *
 * ── POR QUÉ CADA HECHO SE TRADUCE Y NINGUNO SE INTERPRETA ───────────────────────────────────────
 *
 * El stream ya dice de dónde a dónde se movió una tarjeta, cómo nació y qué se decidió al cerrar. Un
 * proyector que dedujera el movimiento comparando con lo anterior estaría reconstruyendo lo que el
 * hecho ya trae — y dos lectores con la misma deducción escrita distinto cuentan historias distintas
 * del mismo stream.
 */
final readonly class SessionProjector
{
    /**
     * El evento como lo necesita una superficie, o `null` si no le dice nada a ninguna.
     *
     * `null` no es un descarte silencioso: es la afirmación de que ese hecho no cambia lo que se ve.
     * Un turno del modelo importa en la conversación y no en el tablero, y forzarlo a producir algo
     * llenaría la superficie de ruido que nadie pidió.
     *
     * @return array{session: string, kind: string, at: int, card?: array<string, mixed>, plan?: array<string, mixed>, ended?: array<string, mixed>, activity?: array<string, mixed>, message?: array<string, mixed>, answered?: array<string, mixed>}|null
     */
    public function project(Event $event): ?array
    {
        $tipo = SessionEvent::tryFrom($event->type);
        if ($tipo === null) {
            // Un tipo que este paquete no conoce no se adivina. Un stream se lee años después de
            // escribirse, y una superficie que inventa qué hacer con lo desconocido pinta cualquier
            // cosa con cara de dato.
            return null;
        }

        $sesion = self::sessionId($event->streamId);
        $base = ['session' => $sesion, 'kind' => $tipo->value, 'at' => $event->seq];
        $p = $event->payload;

        return match ($tipo) {
            SessionEvent::TodoChanged => self::projectTodoChanged($base, $p),
            // EVIDENCE IS ITS OWN KIND: it does not move a card, it VOUCHES for one. A surface paints
            // it beside the todo it closes — or on its own when it is not yet tied — and the reference
            // is the load-bearing part, because it is what a reader follows to re-check the claim.
            SessionEvent::EvidenceRecorded => self::projectEvidenceRecorded($base, $p),
            SessionEvent::PlanSet => self::projectPlanSet($base, $p),
            SessionEvent::EndedWithOpenWork => self::projectEndedWithOpenWork($base, $p),
            SessionEvent::TodosTransferred => self::projectTodosTransferred($base, $p),
            SessionEvent::Ended => self::projectEnded($base, $p),
            // THE WHOLE QUESTION TRAVELS, not just its text (greenhouse decisions/0257).
            SessionEvent::QuestionAsked => self::projectQuestionAsked($base, $p),
            // ANSWERING PROJECTS: it is what clears the waiting banner (greenhouse decisions/0258).
            SessionEvent::QuestionAnswered => self::projectQuestionAnswered($base, $p),
            // ── ACTIVIDAD: EN QUÉ ESTÁ LA SESIÓN AHORA MISMO ───────────────────────────────
            // Un turno se proyecta una vez, entero, y cada superficie toma lo que le sirve (greenhouse decisions/0258).
            SessionEvent::Turn => self::projectTurn($base, $p),
            // THE LAST RING OF EVERY RUN (greenhouse decisions/0514).
            SessionEvent::RunTerminated => self::projectRunTerminated($base, $p),
            // A MESSAGE IS ITS OWN KIND, not an activity turn.
            SessionEvent::MessageSent => self::projectMessageSent($base, $p),
            SessionEvent::ToolCalled => self::projectToolCalled($base, $p),
            // The ordering obligation is painted because it explains why a call did not proceed.
            SessionEvent::PrerequisiteSet => self::projectPrerequisiteSet($base, $p),
            SessionEvent::OptionRemoved => self::projectOptionRemoved($base, $p),
            // THE GOAL CHANGING IS PAINTED (greenhouse decisions/0202).
            SessionEvent::GoalChanged => self::projectGoalChanged($base, $p),
            // Lo que no cambia lo que se ve: permisos, compactación, cambios de modo, apertura, y
            // el cierre de la ventana para contestar. Van explícitos y no en un `default`
            // para que agregar un evento nuevo obligue a decidir si se pinta — un `default`
            // silencioso haría que el siguiente hecho nazca invisible.
            //
            // ── THE EXECUTED OPERATION IS NOT A PER-EVENT CARD (greenhouse evidence/0284 → 0285) ────
            // The board's unit is the assistant TURN, folded by {@see boardCards()} from the whole stream.
            SessionEvent::OperationExecuted,
            // ── LA ENTRADA NO SE PROYECTA AQUI, Y ES UNA DECISION ───────────────────────────
            // Esta es la vista del HUMANO en vivo: lo que esta pasando y lo que espera respuesta.
            SessionEvent::SystemSet,
            // THE OWNERSHIP ASSERTION IS NOT PAINTED: unverified on this surface, it means nothing
            // yet (greenhouse decisions/0056, evidence/0254).
            SessionEvent::OwnershipAsserted,
            // The sequence receipt and its citations are audit material with the same caveat.
            SessionEvent::SequenceAuthorized,
            SessionEvent::AuthorizationCited,
            SessionEvent::AuthorizationReleased,
            // A composition receipt is for the AUDIT surface (greenhouse decisions/0059, evidence/0240).
            SessionEvent::CeilingComposed,
            // Trial facts (greenhouse decisions/0069) are audit material too.
            SessionEvent::TrialRunRecorded,
            SessionEvent::EffectObserved,
            SessionEvent::TrialPromoted,
            SessionEvent::TrialDiscarded,
            // A paused/resumed sequence (H-PERSIST-1, greenhouse decisions/0076) is not painted here.
            SessionEvent::SequencePaused,
            SessionEvent::SequenceResumed,
            SessionEvent::ModelCalled,
            SessionEvent::ModelReturned,
            SessionEvent::ModelReasoned,
            SessionEvent::Started,
            SessionEvent::Compacted,
            SessionEvent::AnswerWindowClosed,
            SessionEvent::PermissionGranted,
            SessionEvent::PermissionRevoked,
            // A recorded compensation is a RECIPE, not a turn.
            SessionEvent::CompensationRecorded,
            SessionEvent::ModeChanged => null,
        };
    }

    /**
     * Todo lo pintable de un stream, en orden.
     *
     * Existe para que una superficie que llega tarde pueda ponerse al día con la misma traducción con
     * la que va a recibir lo que siga. Dos caminos —uno para la historia y otro para lo nuevo— son dos
     * oportunidades de pintar distinto el mismo hecho.
     *
     * @param list<Event> $events
     *
     * @return list<array<string, mixed>>
     */
    public function projectAll(array $events): array
    {
        $salida = [];
        foreach ($events as $evento) {
            $proyectado = $this->project($evento);
            if ($proyectado !== null) {
                $salida[] = $proyectado;
            }
        }

        return $salida;
    }

    /**
     * The board as a FOLD, not a per-event projection: one card per assistant turn, aggregating the
     * work that turn did — the operations and tool calls the runtime already recorded between it and
     * the next turn — with `mutated` true when a governed operation ran. The work unit is the turn
     * (greenhouse evidence/0285), read from stream ORDER, with zero agent narration: eight tool calls
     * in one turn are one card, not eight. Explicit `TodoChanged` cards keep their place beside the
     * derived ones — the todo lost the monopoly on the board, not the capability.
     *
     * This is a divergent translation of the same stream {@see project()} renders per-event for the
     * transcript. That is deliberate: the board and the transcript are two views of one stream, and
     * two translations of one stream diverge, so the board folds where the transcript maps.
     *
     * @param list<\Milpa\EventStore\Event> $events
     *
     * @return list<array{session: string, kind: string, at: int, card: array<string, mixed>}>
     */
    public function boardCards(array $events): array
    {
        $sesion = '';
        $turnSeq = null;
        $ultimoTurno = null;
        $turnCards = [];
        $todoCards = [];
        foreach ($events as $event) {
            $tipo = SessionEvent::tryFrom($event->type);
            if ($tipo === null) {
                continue;
            }
            if ($sesion === '') {
                $sesion = self::sessionId($event->streamId);
            }
            $p = $event->payload;

            if ($tipo === SessionEvent::Turn) {
                // ANY turn opens a work cycle, not only an assistant one (greenhouse evidence/0287).
                $turnSeq = $event->seq;
                $ultimoTurno = $event->seq;

                continue;
            }

            if ($tipo === SessionEvent::ToolCalled || $tipo === SessionEvent::OperationExecuted) {
                if ($turnSeq === null) {
                    continue; // work before any turn belongs to no cycle
                }
                self::recordTurnCardWork($turnCards, $sesion, $turnSeq, $tipo, $p);

                continue;
            }

            if ($tipo === SessionEvent::TodoChanged) {
                $id = self::stringField($p, 'id');
                $todoCards[$id] = self::boardTodoCard($sesion, $event->seq, $id, $p);
            }
        }

        // A cycle is `doing` while it is the last turn opened (the agent is still in it); once a later
        // turn exists — the assistant's response, or the next user message — the work it held is `done`.
        // Derived from stream order alone, never asked of the agent.
        foreach ($turnCards as &$carta) {
            $carta['card']['to'] = ($carta['at'] === $ultimoTurno) ? 'doing' : 'done';
        }
        unset($carta);

        // The todo card surfaces the DERIVED work state of the artifact it names, so «done but
        // unverified» and «attempted but not materialized» are visible states, not prose. Derived
        // through SessionFacts — the one projection every artifact query reads — never by a second
        // matching authority here; `null` is the honest answer for a card naming nothing touched.
        if ($todoCards !== []) {
            $facts = SessionFacts::fromEvents($sesion, $events);
            foreach ($todoCards as &$tarjeta) {
                $estado = $facts->workStateForTodo((string) $tarjeta['card']['id']);
                $tarjeta['card']['workState'] = $estado['state'] ?? null;
                $tarjeta['card']['workStateArtifact'] = $estado['artifact'] ?? null;
            }
            unset($tarjeta);
        }

        return array_values(array_merge($turnCards, $todoCards));
    }

    /**
     * @param array{session: string, kind: string, at: int} $base
     * @param array<string, mixed>                          $p
     *
     * @return array{session: string, kind: string, at: int, card: array<string, mixed>}
     */
    private static function projectTodoChanged(array $base, array $p): array
    {
        return [
            ...$base,
            'kind' => 'card',
            'card' => [
                'id' => self::stringField($p, 'id'),
                'text' => self::stringField($p, 'text'),
                // LA COLUMNA A LA QUE VA y LA QUE DEJA. `from` en `null` significa que nació ahí:
                // la tarjeta no cruzó nada, y una superficie que la anime como si hubiera cruzado
                // estaría contando un movimiento que no ocurrió.
                'to' => self::stringField($p, 'status'),
                'from' => self::nullableStringField($p, 'from'),
                'version' => self::intField($p, 'version', 1),
                'origin' => self::nullableStringField($p, 'origin'),
                'inheritedFrom' => self::nullableArrayField($p, 'inheritedFrom'),
                // WHETHER A `done` IS BACKED BY VERIFIABLE EVIDENCE, so a stateless surface can
                // flag an unevidenced done without holding the whole fold.
                'evidenced' => self::nullableBoolField($p, 'evidenced'),
            ],
        ];
    }

    /**
     * @param array{session: string, kind: string, at: int} $base
     * @param array<string, mixed>                          $p
     *
     * @return array{session: string, kind: string, at: int, card: array<string, mixed>}
     */
    private static function projectEvidenceRecorded(array $base, array $p): array
    {
        return [
            ...$base,
            'kind' => 'evidence',
            'card' => [
                'id' => self::stringField($p, 'id'),
                'evidenceKind' => self::stringField($p, 'kind'),
                'reference' => self::stringField($p, 'reference'),
                'todo' => self::nullableStringField($p, 'todo'),
                'detail' => self::nullableStringField($p, 'detail'),
            ],
        ];
    }

    /**
     * @param array{session: string, kind: string, at: int} $base
     * @param array<string, mixed>                          $p
     *
     * @return array{session: string, kind: string, at: int, plan: array<string, mixed>}
     */
    private static function projectPlanSet(array $base, array $p): array
    {
        return [
            ...$base,
            'kind' => 'plan',
            'plan' => [
                'text' => self::stringField($p, 'plan'),
                'version' => self::intField($p, 'version', 1),
                'supersedes' => self::nullableIntField($p, 'supersedes'),
            ],
        ];
    }

    /**
     * @param array{session: string, kind: string, at: int} $base
     * @param array<string, mixed>                          $p
     *
     * @return array{session: string, kind: string, at: int, ended: array<string, mixed>}
     */
    private static function projectEndedWithOpenWork(array $base, array $p): array
    {
        return [
            ...$base,
            'kind' => 'open-work',
            'ended' => ['todos' => self::arrayField($p, 'todos')],
        ];
    }

    /**
     * @param array{session: string, kind: string, at: int} $base
     * @param array<string, mixed>                          $p
     *
     * @return array{session: string, kind: string, at: int, ended: array<string, mixed>}
     */
    private static function projectTodosTransferred(array $base, array $p): array
    {
        return [
            ...$base,
            'kind' => 'transferred',
            'ended' => [
                'to' => self::stringField($p, 'to'),
                'todos' => self::arrayField($p, 'todos'),
            ],
        ];
    }

    /**
     * @param array{session: string, kind: string, at: int} $base
     * @param array<string, mixed>                          $p
     *
     * @return array{session: string, kind: string, at: int, ended: array<string, mixed>}
     */
    private static function projectEnded(array $base, array $p): array
    {
        return [
            ...$base,
            'kind' => 'ended',
            'ended' => ['because' => self::stringField($p, 'because')],
        ];
    }

    /**
     * @param array{session: string, kind: string, at: int} $base
     * @param array<string, mixed>                          $p
     *
     * @return array{session: string, kind: string, at: int, ended: array<string, mixed>}
     */
    private static function projectQuestionAsked(array $base, array $p): array
    {
        return [
            ...$base,
            'kind' => 'waiting',
            'ended' => [
                'id' => self::stringField($p, 'id'),
                'question' => self::stringField($p, 'question'),
                'options' => array_values(array_filter(
                    self::arrayField($p, 'options'),
                    static fn (mixed $o): bool => \is_string($o) && $o !== '',
                )),
                'why' => self::stringField($p, 'why'),
                // The STABLE code (`permission`, `signature`, `target_not_named`), so a projection can
                // group pauses by cause without parsing prose that gets rewritten and translated.
                'reason' => self::stringField($p, 'reason'),
            ],
        ];
    }

    /**
     * @param array{session: string, kind: string, at: int} $base
     * @param array<string, mixed>                          $p
     *
     * @return array{session: string, kind: string, at: int, answered: array<string, mixed>}
     */
    private static function projectQuestionAnswered(array $base, array $p): array
    {
        return [
            ...$base,
            'kind' => 'answered',
            'answered' => [
                // WHICH question was answered (greenhouse decisions/0258); actor and executor travel untouched.
                'id' => self::stringField($p, 'id'),
                'answer' => self::stringField($p, 'answer'),
                'by' => self::nullableArrayField($p, 'by'),
                'executor' => self::nullableStringField($p, 'executor'),
            ],
        ];
    }

    /**
     * @param array{session: string, kind: string, at: int} $base
     * @param array<string, mixed>                          $p
     *
     * @return array{session: string, kind: string, at: int, activity: array<string, mixed>}
     */
    private static function projectTurn(array $base, array $p): array
    {
        $role = self::stringField($p, 'role');

        return [
            ...$base,
            'kind' => 'activity',
            'activity' => [
                // `user` significa que la pregunta ya está guardada y el modelo tiene la palabra;
                // `assistant`, que contestó. Son los dos extremos de la espera.
                'state' => $role === 'assistant' ? 'ready' : 'thinking',
                'detail' => null,
                'role' => $role,
                'text' => self::stringField($p, 'content'),
            ],
        ];
    }

    /**
     * @param array{session: string, kind: string, at: int} $base
     * @param array<string, mixed>                          $p
     *
     * @return array{session: string, kind: string, at: int, run: array{reason: string}}
     */
    private static function projectRunTerminated(array $base, array $p): array
    {
        return [
            ...$base,
            'kind' => 'run_ended',
            'run' => [
                'reason' => self::stringField($p, 'reason'),
            ],
        ];
    }

    /**
     * @param array{session: string, kind: string, at: int} $base
     * @param array<string, mixed>                          $p
     *
     * @return array{session: string, kind: string, at: int, message: array<string, mixed>}
     */
    private static function projectMessageSent(array $base, array $p): array
    {
        return [
            ...$base,
            'kind' => 'message',
            'message' => [
                'from' => self::stringField($p, 'from', '(unknown)'),
                'content' => self::stringField($p, 'content'),
            ],
        ];
    }

    /**
     * @param array{session: string, kind: string, at: int} $base
     * @param array<string, mixed>                          $p
     *
     * @return array{session: string, kind: string, at: int, activity: array<string, mixed>}
     */
    private static function projectToolCalled(array $base, array $p): array
    {
        return [
            ...$base,
            'kind' => 'activity',
            'activity' => [
                'state' => 'tool',
                // EL NOMBRE, que es lo que hace observable que algo pasa.
                'detail' => self::nullableStringField($p, 'tool'),
                'mutating' => ($p['mutating'] ?? false) === true,
                'ok' => ($p['ok'] ?? true) === true,
                // LO QUE LA HERRAMIENTA CONTESTÓ, tal cual quedó guardado.
                'result' => self::nullableStringField($p, 'result'),
            ],
        ];
    }

    /**
     * @param array{session: string, kind: string, at: int} $base
     * @param array<string, mixed>                          $p
     *
     * @return array{session: string, kind: string, at: int, activity: array<string, mixed>}
     */
    private static function projectPrerequisiteSet(array $base, array $p): array
    {
        return [
            ...$base,
            'kind' => 'prerequisite-set',
            'activity' => [
                'state' => 'prerequisite-set',
                'detail' => implode(', ', array_filter(
                    self::arrayField($p, 'tools'),
                    static fn (mixed $t): bool => \is_string($t),
                )) ?: null,
            ],
        ];
    }

    /**
     * @param array{session: string, kind: string, at: int} $base
     * @param array<string, mixed>                          $p
     *
     * @return array{session: string, kind: string, at: int, activity: array<string, mixed>}
     */
    private static function projectOptionRemoved(array $base, array $p): array
    {
        $reason = self::arrayField($p, 'reason');

        return [
            ...$base,
            'kind' => 'option-removed',
            'activity' => [
                'state' => 'option-removed',
                'detail' => self::nullableStringField($p, 'option'),
                // EL CÓDIGO va aparte del mensaje: una superficie agrupa por código y muestra el
                // mensaje, y ninguna tiene que leer prosa para saber de qué motivo se trata.
                'why' => self::nullableStringField($reason, 'code'),
                'detailWhy' => self::nullableStringField($reason, 'message'),
            ],
        ];
    }

    /**
     * @param array{session: string, kind: string, at: int} $base
     * @param array<string, mixed>                          $p
     *
     * @return array{session: string, kind: string, at: int, activity: array<string, mixed>}
     */
    private static function projectGoalChanged(array $base, array $p): array
    {
        $goal = self::stringField($p, 'goal');

        return [
            ...$base,
            'kind' => 'goal-changed',
            'activity' => [
                'state' => 'goal-changed',
                'detail' => $goal !== '' ? $goal : null,
            ],
        ];
    }

    /**
     * @param array<string, array{session: string, kind: string, at: int, card: array<string, mixed>}> $turnCards
     * @param array<string, mixed>                                                                     $p
     */
    private static function recordTurnCardWork(
        array &$turnCards,
        string $sesion,
        int $turnSeq,
        SessionEvent $tipo,
        array $p,
    ): void {
        $esOperacion = $tipo === SessionEvent::OperationExecuted;
        $nombre = self::stringField($p, $esOperacion ? 'operation' : 'tool', '?');
        $muta = $esOperacion || ($p['mutating'] ?? false) === true;
        $clave = 'turn:' . $turnSeq;
        if (!isset($turnCards[$clave])) {
            $turnCards[$clave] = [
                'session' => $sesion,
                'kind' => 'card',
                'at' => $turnSeq,
                'card' => ['id' => $clave, 'operations' => [], 'mutated' => false, 'text' => '', 'to' => 'done', 'from' => null, 'origin' => 'turn'],
            ];
        }
        $turnCards[$clave]['card']['operations'][] = $nombre;
        $turnCards[$clave]['card']['mutated'] = $turnCards[$clave]['card']['mutated'] || $muta;
        $turnCards[$clave]['card']['text'] = implode(' · ', $turnCards[$clave]['card']['operations']);
    }

    /**
     * @param array<string, mixed> $p
     *
     * @return array{session: string, kind: string, at: int, card: array<string, mixed>}
     */
    private static function boardTodoCard(string $sesion, int $seq, string $id, array $p): array
    {
        return [
            'session' => $sesion,
            'kind' => 'card',
            'at' => $seq,
            'card' => [
                'id' => $id,
                'text' => self::stringField($p, 'text'),
                'to' => self::stringField($p, 'status'),
                'from' => self::nullableStringField($p, 'from'),
                'origin' => 'todo',
            ],
        ];
    }

    private static function sessionId(string $streamId): string
    {
        return str_starts_with($streamId, SessionStore::PREFIX)
            ? substr($streamId, \strlen(SessionStore::PREFIX))
            : $streamId;
    }

    /**
     * @param array<mixed> $payload
     */
    private static function stringField(array $payload, string $key, string $default = ''): string
    {
        return \is_string($payload[$key] ?? null) ? $payload[$key] : $default;
    }

    /**
     * @param array<mixed> $payload
     */
    private static function nullableStringField(array $payload, string $key): ?string
    {
        return \is_string($payload[$key] ?? null) ? $payload[$key] : null;
    }

    /**
     * @param array<mixed> $payload
     */
    private static function intField(array $payload, string $key, int $default): int
    {
        return \is_int($payload[$key] ?? null) ? $payload[$key] : $default;
    }

    /**
     * @param array<mixed> $payload
     */
    private static function nullableIntField(array $payload, string $key): ?int
    {
        return \is_int($payload[$key] ?? null) ? $payload[$key] : null;
    }

    /**
     * @param array<mixed> $payload
     *
     * @return array<mixed>
     */
    private static function arrayField(array $payload, string $key): array
    {
        return \is_array($payload[$key] ?? null) ? $payload[$key] : [];
    }

    /**
     * @param array<mixed> $payload
     *
     * @return array<mixed>|null
     */
    private static function nullableArrayField(array $payload, string $key): ?array
    {
        return \is_array($payload[$key] ?? null) ? $payload[$key] : null;
    }

    /**
     * @param array<mixed> $payload
     */
    private static function nullableBoolField(array $payload, string $key): ?bool
    {
        return \is_bool($payload[$key] ?? null) ? $payload[$key] : null;
    }
}
