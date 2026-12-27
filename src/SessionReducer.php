<?php

/**
 * This file is part of Milpa Agent — long-running coding sessions for the Milpa PHP framework.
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
 * Convierte el stream de una sesión en la {@see Session} que resulta de él.
 *
 * ── PURO, Y POR ESO CONFIABLE ───────────────────────────────────────────────────────────────────
 *
 * No lee reloj, no escribe, no llama a nadie: los mismos eventos dan la misma sesión, siempre. Eso es
 * lo que permite contestar «¿cómo se veía esto en el paso 12?» reproduciendo un prefijo, y lo que
 * hace que una prueba de una sesión de cuarenta pasos sea un arreglo de eventos y no una simulación.
 *
 * El `match` es EXHAUSTIVO sobre {@see SessionEvent} a propósito. Un caso nuevo sin manejar aquí no
 * compila — mientras que con cadenas se apendaría igual y desaparecería al reconstruir, que es la peor
 * forma de perder un dato: la que parece que lo guardó.
 */
final readonly class SessionReducer
{
    /** The question reasons whose answer AUTHORIZES a call instead of choosing between values. */
    private const CONSENT_REASONS = ['permission', 'target_not_named', 'signature'];

    /**
     * Reproduce el stream de una sesión y devuelve la sesión que resulta.
     *
     * El orden es el del stream y no se ordena aquí: quien lo guarda ya lo devuelve en orden, y
     * reordenarlo por secuencia escondería un almacén que dejó de hacerlo.
     *
     * @param list<Event> $events
     */
    public function reduce(string $id, array $events): Session
    {
        $goal = '';
        $startedBy = null;
        $mode = AutonomyMode::Ask;
        /** @var list<array{role: string, content: string, seq: int}> $turnos */
        $turnos = [];
        $plan = null;
        $planVersion = 0;
        $herramientas = 0;
        $mutaciones = 0;
        $parentId = null;
        /** @var array<string, Todo> $todos */
        $todos = [];
        /** @var list<Evidence> $evidencias */
        $evidencias = [];
        /** @var list<string> $permisos */
        $permisos = [];
        /** @var array<string, list<?array<string, mixed>>> $sobres operación → sobres, null = sí pelón */
        $sobres = [];
        /** @var list<string> $retiradas */
        $retiradas = [];

        /** @var list<string> $primero */
        $primero = [];

        $huboObligacion = false;
        $resumen = null;
        $compactadoHasta = 0;
        $pregunta = null;
        $secuenciaPausada = null;
        /** @var list<array{question: string, answer: string, by?: Principal|null, executor?: string|null, reason?: string|null, why?: string|null, expired?: string}> $decisiones */
        $decisiones = [];
        $terminada = null;
        /** @var array<string, mixed>|null $ownership */
        $ownership = null;
        /** @var array{operation: string, receipt: array<string, mixed>, seq: int}|null $autorizacion */
        $autorizacion = null;

        foreach ($events as $evento) {
            $tipo = SessionEvent::tryFrom($evento->type);
            if ($tipo === null) {
                // Un tipo que este paquete no conoce se IGNORA en vez de tumbar la reconstrucción: el
                // stream puede traer eventos de una versión más nueva, o de otro productor que comparte
                // almacén. Reventar aquí haría que una sesión vieja dejara de poder leerse por algo que
                // se agregó después.
                continue;
            }

            $p = $evento->payload;

            match ($tipo) {
                SessionEvent::Started => [$goal, $mode, $startedBy, $parentId] = self::startedState($p),
                SessionEvent::Turn => $turnos[] = self::turnEntry($p, $evento->seq),
                // A MESSAGE ENTERS THE CONVERSATION AS `user`, with the sender inside the text.
                SessionEvent::MessageSent => $turnos[] = self::messageTurnEntry($p, $evento->seq),
                // Una llamada a herramienta es parte de la conversación que el modelo tiene que ver.
                SessionEvent::ToolCalled => $primero = $this->applyToolCalled($primero, $herramientas, $mutaciones, $turnos, $p, $evento->seq),
                SessionEvent::Compacted => [$resumen, $compactadoHasta] = self::compactedState($p, $resumen, $compactadoHasta),
                SessionEvent::PlanSet => [$primero, $plan, $planVersion] = $this->applyPlanSet($primero, $plan, $planVersion, $p),
                // EL ORIGEN SOBREVIVE AL MOVIMIENTO: conservarlo es trabajo del fold, no del hecho.
                SessionEvent::TodoChanged => $primero = $this->applyTodoChanged($primero, $todos, $p),
                // EVIDENCE ACCUMULATES, it is never overwritten.
                SessionEvent::EvidenceRecorded => $evidencias[] = Evidence::fromArray($p),
                SessionEvent::QuestionAsked => $pregunta = PendingQuestion::fromArray($p),
                // Contestar cierra la pregunta ABIERTA, y la respuesta entra como turno.
                SessionEvent::QuestionAnswered => $pregunta = self::applyQuestionAnswered($decisiones, $turnos, $pregunta, $p, $evento->seq),
                // Cerrar la ventana cierra la pregunta y DEJA CONSTANCIA sin inventar un turno humano.
                SessionEvent::AnswerWindowClosed => $pregunta = self::applyAnswerWindowClosed($decisiones, $pregunta, $p),
                // A REMOVED OPTION DOES NOT COME BACK in this session.
                SessionEvent::OptionRemoved => $retiradas = self::withRemovedOption($retiradas, $p),
                // REPLACED, never accumulated: the standing obligation is the last one declared.
                SessionEvent::PrerequisiteSet => [$primero, $huboObligacion] = self::prerequisiteState($p),
                // THE ASSERTION FOLDS AS DATA, AND THE LAST ONE WINS (greenhouse decisions/0056, evidence/0254).
                SessionEvent::OwnershipAsserted => $ownership = $this->assertionFrom($p, $ownership),
                // THE RECEIPT FOLDS AS DATA TOO, and the last one wins (decisions/0500).
                SessionEvent::SequenceAuthorized => $autorizacion = $this->authorizationFrom($p, $evento->seq, $autorizacion),
                SessionEvent::AuthorizationReleased => $autorizacion = null,
                SessionEvent::PermissionGranted => [$permisos, $sobres] = [$this->conPermiso($permisos, $p), $this->conSobre($sobres, $p)],
                SessionEvent::PermissionRevoked => [$permisos, $sobres] = [$this->sinPermiso($permisos, $p), $this->sinSobre($sobres, $p)],
                SessionEvent::ModeChanged => $mode = self::modeFromPayload($p, $mode),
                SessionEvent::GoalChanged => $goal = self::stringOr($p, 'goal', $goal),
                // A PAUSED SEQUENCE STOPS THE SESSION (H-PERSIST-1, greenhouse decisions/0076).
                SessionEvent::SequencePaused => $secuenciaPausada = PausedSequence::fromArray($p),
                SessionEvent::SequenceResumed => $secuenciaPausada = null,
                SessionEvent::Ended => $terminada = self::stringOr($p, 'because', 'sin motivo'),
                // Audit and boundary facts that intentionally do not change the session fold — listed
                // explicitly so any new SessionEvent forces a deliberate decision here.
                SessionEvent::AuthorizationCited,
                SessionEvent::SystemSet,
                SessionEvent::OperationExecuted,
                SessionEvent::EndedWithOpenWork,
                SessionEvent::TodosTransferred,
                SessionEvent::ModelCalled,
                SessionEvent::ModelReturned,
                SessionEvent::ModelReasoned,
                SessionEvent::CeilingComposed,
                SessionEvent::TrialRunRecorded,
                SessionEvent::EffectObserved,
                SessionEvent::TrialPromoted,
                SessionEvent::TrialDiscarded,
                SessionEvent::RunTerminated,
                SessionEvent::CompensationRecorded => null,
            };
        }

        return new Session(
            id: $id,
            goal: $goal,
            parentId: $parentId,
            mode: $mode,
            turns: $turnos,
            plan: $plan,
            planVersion: $planVersion,
            toolCalls: $herramientas,
            mutations: $mutaciones,
            todos: array_values($todos),
            permissions: $permisos,
            envelopes: $sobres,
            removedOptions: $retiradas,
            runFirst: $primero,
            obligationDeclared: $huboObligacion,
            summary: $resumen,
            compactedThrough: $compactadoHasta,
            question: $pregunta,
            pausedSequence: $secuenciaPausada,
            decisions: $decisiones,
            endedBecause: $terminada,
            startedBy: $startedBy,
            ownershipAssertion: $ownership,
            // An ended session continues nothing, so it cites nothing either.
            sequenceAuthorization: $terminada === null ? $autorizacion : null,
            evidence: $evidencias,
        );
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{0: string, 1: AutonomyMode, 2: ?Principal, 3: ?string}
     */
    private static function startedState(array $payload): array
    {
        $goal = self::stringOr($payload, 'goal', '');
        $mode = self::modeFromPayload($payload, AutonomyMode::Ask);
        // Who opened it, read from the record — never from the environment (evidence/0209).
        $startedBy = \is_array($payload['by'] ?? null) ? Principal::fromArray($payload['by']) : null;
        // La filiación viaja en el evento de apertura y en ningún otro.
        $parentId = self::stringOr($payload, 'parentId', '');

        return [$goal, $mode, $startedBy, $parentId !== '' ? $parentId : null];
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{role: string, content: string, seq: int}
     */
    private static function turnEntry(array $payload, int $seq): array
    {
        return [
            'role' => self::stringOr($payload, 'role', 'user'),
            'content' => self::stringOr($payload, 'content', ''),
            'seq' => $seq,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{role: string, content: string, seq: int}
     */
    private static function messageTurnEntry(array $payload, int $seq): array
    {
        return [
            'role' => 'user',
            'content' => sprintf(
                '■ mensaje de «%s»: %s',
                self::stringOr($payload, 'from', '(desconocido)'),
                self::stringOr($payload, 'content', ''),
            ),
            'seq' => $seq,
        ];
    }

    /**
     * @param list<string>                                         $primero
     * @param list<array{role: string, content: string, seq: int}> $turnos
     * @param array<string, mixed>                                 $payload
     *
     * @return list<string>
     */
    private function applyToolCalled(
        array $primero,
        int &$herramientas,
        int &$mutaciones,
        array &$turnos,
        array $payload,
        int $seq,
    ): array {
        // AN OBLIGATION THAT WAS MET STOPS BEING ONE.
        $remaining = PrerequisiteCompletion::of($payload)
            ? $this->sinCumplir($primero, self::stringOr($payload, 'tool', ''))
            : $primero;

        ++$herramientas;
        if (($payload['mutating'] ?? false) === true) {
            ++$mutaciones;
        }

        $tool = self::stringOr($payload, 'tool', '?');
        $result = self::stringOr($payload, 'result', '');
        $turnos[] = [
            'role' => 'tool',
            'content' => $tool . ' → ' . $result,
            'seq' => $seq,
            'tool' => $tool,
            'result' => $result,
        ];

        return $remaining;
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{0: ?string, 1: int}
     */
    private static function compactedState(array $payload, ?string $resumen, int $compactadoHasta): array
    {
        return [
            \is_string($payload['summary'] ?? null) ? $payload['summary'] : $resumen,
            \is_int($payload['through'] ?? null) ? $payload['through'] : $compactadoHasta,
        ];
    }

    /**
     * @param list<string>         $primero
     * @param array<string, mixed> $payload
     *
     * @return array{0: list<string>, 1: ?string, 2: int}
     */
    private function applyPlanSet(array $primero, ?string $plan, int $planVersion, array $payload): array
    {
        // The bookkeeping tools do not travel through `session.tool_called`: they discharge obligations here too.
        return [
            $this->sinCumplir($primero, 'plan'),
            \is_string($payload['plan'] ?? null) ? $payload['plan'] : $plan,
            \is_int($payload['version'] ?? null) ? $payload['version'] : max(1, $planVersion),
        ];
    }

    /**
     * @param list<string>         $primero
     * @param array<string, Todo>  $todos
     * @param array<string, mixed> $payload
     *
     * @return list<string>
     */
    private function applyTodoChanged(array $primero, array &$todos, array $payload): array
    {
        $todoId = self::stringOr($payload, 'id', '');
        $todos[$todoId] = $this->conOrigen(Todo::fromArray($payload), $todos[$todoId] ?? null);

        return $this->sinCumplir($primero, 'todo');
    }

    /**
     * @param list<array{question: string, answer: string, by?: Principal|null, executor?: string|null, reason?: string|null, why?: string|null, expired?: string}> $decisiones
     * @param list<array{role: string, content: string, seq: int}>                                                                                                  $turnos
     * @param array<string, mixed>                                                                                                                                  $payload
     */
    private static function applyQuestionAnswered(
        array &$decisiones,
        array &$turnos,
        ?PendingQuestion $pregunta,
        array $payload,
        int $seq,
    ): null {
        $answer = self::stringOr($payload, 'answer', '');

        // El PAR se guarda aquí y no se deriva después: cuando llega la respuesta, la pregunta abierta
        // todavía se conoce, junto con su motivo y objeto para el contrato de intención (ADR-0044).
        $decisiones[] = [
            'question' => $pregunta !== null ? $pregunta->question : '',
            'answer' => $answer,
            'by' => \is_array($payload['by'] ?? null) ? Principal::fromArray($payload['by']) : null,
            'executor' => \is_string($payload['executor'] ?? null) ? $payload['executor'] : null,
            'reason' => $pregunta?->reason,
            'why' => $pregunta?->why,
        ];
        $turnos[] = [
            'role' => 'user',
            'content' => self::answerWithItsObject($answer, $pregunta),
            'seq' => $seq,
        ];

        return null;
    }

    /**
     * @param list<array{question: string, answer: string, by?: Principal|null, executor?: string|null, reason?: string|null, why?: string|null, expired?: string}> $decisiones
     * @param array<string, mixed>                                                                                                                                  $payload
     */
    private static function applyAnswerWindowClosed(
        array &$decisiones,
        ?PendingQuestion $pregunta,
        array $payload,
    ): null {
        $decisiones[] = [
            'question' => $pregunta !== null ? $pregunta->question : '',
            'answer' => '',
            'expired' => self::stringOr($payload, 'at', ''),
        ];

        return null;
    }

    /**
     * @param list<string>         $retiradas
     * @param array<string, mixed> $payload
     *
     * @return list<string>
     */
    private static function withRemovedOption(array $retiradas, array $payload): array
    {
        $option = self::stringOr($payload, 'option', '');
        if ($option === '' || \in_array($option, $retiradas, true)) {
            return $retiradas;
        }

        return [...$retiradas, $option];
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{0: list<string>, 1: bool}
     */
    private static function prerequisiteState(array $payload): array
    {
        $primero = array_values(array_filter(
            \is_array($payload['tools'] ?? null) ? $payload['tools'] : [],
            static fn (mixed $t): bool => \is_string($t) && trim($t) !== '',
        ));

        return [$primero, $primero !== []];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function modeFromPayload(array $payload, AutonomyMode $fallback): AutonomyMode
    {
        return AutonomyMode::tryFrom(self::stringOr($payload, 'mode', '')) ?? $fallback;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function stringOr(array $payload, string $key, string $fallback): string
    {
        return \is_string($payload[$key] ?? null) ? $payload[$key] : $fallback;
    }

    /**
     * An answer as the model reads it: the answer AND what it answers (greenhouse decisions/0466).
     *
     * Folded bare, a resumed session read `user: sí` next to `user: continue` and nothing said what the
     * «sí» approved — measured: the resident sometimes promoted the trial it had been asked about and
     * sometimes redid the work in a new one (evidence/1000). The pair is known right here and nowhere
     * later, so the turn carries the question and, when the question names one, the operation and the
     * arguments that were consented.
     */
    private static function answerWithItsObject(string $answer, ?PendingQuestion $question): string
    {
        if ($question === null || trim($question->question) === '') {
            return $answer;
        }
        $what = '';
        $why = \is_string($question->why) ? json_decode($question->why, true) : null;
        if (\is_array($why) && \is_string($why['operation'] ?? null) && $why['operation'] !== '') {
            $arguments = \is_array($why['arguments'] ?? null) && $why['arguments'] !== []
                ? ' ' . json_encode($why['arguments'], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES)
                : '';
            $what = ' [' . $why['operation'] . $arguments . ']';
        }

        $turn = $answer . ' — answering: «' . $question->question . '»' . $what;

        // CONSENT IS NOT EXECUTION. Carrying the object was not enough: a resident read
        // «sí — answering … [sandbox:promote {…}]» and reasoned «the promotion went through», then
        // observed a house that had nothing (greenhouse evidence/1001). An answer to a consent question
        // authorizes a call; it runs nothing, and the turn says so.
        if ($what !== '' && \in_array($question->reason, self::CONSENT_REASONS, true)) {
            $turn .= '. This is consent only: nothing has run yet. If it allows the call, make the call to run it.';
        }

        return $turn;
    }

    /**
     * The sequence receipt an event carries, or the previous one when the event is malformed.
     *
     * @param array<string, mixed>                                                   $payload
     * @param array{operation: string, receipt: array<string, mixed>, seq: int}|null $previous
     *
     * @return array{operation: string, receipt: array<string, mixed>, seq: int}|null
     */
    private function authorizationFrom(array $payload, int $seq, ?array $previous): ?array
    {
        $operation = $payload['operation'] ?? null;
        $receipt = $payload['receipt'] ?? null;
        if (!\is_string($operation) || $operation === '' || !\is_array($receipt)) {
            return $previous;
        }

        /** @var array<string, mixed> $receipt */
        return ['operation' => $operation, 'receipt' => $receipt, 'seq' => $seq];
    }

    /**
     * The assertion an ownership event carries, EXACTLY as persisted — or the previous one when
     * the event carries none.
     *
     * Untouched on purpose: the consumer re-verifies these bytes against their signature, and a
     * reducer that «normalised» them would break every honest receipt while fixing nothing — a
     * malformed event in the stream is a fact about the stream, not something to repair on read.
     *
     * @param array<string, mixed>      $payload
     * @param array<string, mixed>|null $previous
     *
     * @return array<string, mixed>|null
     */
    private function assertionFrom(array $payload, ?array $previous): ?array
    {
        $assertion = $payload['assertion'] ?? null;
        if (!\is_array($assertion)) {
            return $previous;
        }

        /** @var array<string, mixed> $assertion */
        return $assertion;
    }

    /** La tarjeta nueva con el origen que ya tenía, si lo tenía: nacer se declara una sola vez. */
    private function conOrigen(Todo $nueva, ?Todo $previa): Todo
    {
        if ($nueva->origin !== null || $previa?->origin === null) {
            return $nueva;
        }

        // EVERY field travels: rebuilding by hand is how a new one goes missing with nothing saying
        // so. `replaces` was lost right here, and the test caught it before it reached any board.
        return new Todo(
            $nueva->id,
            $nueva->text,
            $nueva->status,
            $nueva->version,
            $previa->origin,
            $nueva->mutationsAt,
            $nueva->planVersion,
            $nueva->replaces,
            $nueva->bornInPlan,
        );
    }

    /**
     * @param list<string>         $permisos
     * @param array<string, mixed> $payload
     *
     * @return list<string>
     */
    private function conPermiso(array $permisos, array $payload): array
    {
        $operacion = \is_string($payload['operation'] ?? null) ? $payload['operation'] : '';
        if ($operacion === '' || \in_array($operacion, $permisos, true)) {
            return $permisos;
        }

        $permisos[] = $operacion;

        return $permisos;
    }

    /**
     * The obligation minus what has just run.
     *
     * @param list<string> $pendientes
     *
     * @return list<string>
     */
    private function sinCumplir(array $pendientes, string $corrio): array
    {
        if ($corrio === '' || $pendientes === []) {
            return $pendientes;
        }

        return array_values(array_filter($pendientes, static fn (string $t): bool => $t !== $corrio));
    }

    /**
     * @param list<string>         $permisos
     * @param array<string, mixed> $payload
     *
     * @return list<string>
     */
    private function sinPermiso(array $permisos, array $payload): array
    {
        $operacion = \is_string($payload['operation'] ?? null) ? $payload['operation'] : '';

        return array_values(array_filter($permisos, static fn (string $p): bool => $p !== $operacion));
    }

    /**
     * Registra el SOBRE de este grant junto a los de la misma operación (greenhouse decisions/0067).
     *
     * `null` es un sí pelón; un stream anterior a los sobres trae sólo `operation` y cae ahí. Un
     * sobre mal formado NO se convierte en sí: se ignora el grant entero, porque leer «sobre ilegible»
     * como «sin cota» sería ensanchar por accidente exactamente lo que el sobre vino a acotar.
     *
     * @param array<string, list<?array<string, mixed>>> $sobres
     * @param array<string, mixed>                       $payload
     *
     * @return array<string, list<?array<string, mixed>>>
     */
    private function conSobre(array $sobres, array $payload): array
    {
        $operacion = \is_string($payload['operation'] ?? null) ? $payload['operation'] : '';
        if ($operacion === '') {
            return $sobres;
        }

        $sobre = $payload['envelope'] ?? null;
        if ($sobre !== null && !\is_array($sobre)) {
            return $sobres;
        }

        $sobres[$operacion][] = $sobre;

        return $sobres;
    }

    /**
     * Revocar quita TODOS los sobres de la operación, pelones y apretados por igual.
     *
     * @param array<string, list<?array<string, mixed>>> $sobres
     * @param array<string, mixed>                       $payload
     *
     * @return array<string, list<?array<string, mixed>>>
     */
    private function sinSobre(array $sobres, array $payload): array
    {
        $operacion = \is_string($payload['operation'] ?? null) ? $payload['operation'] : '';
        unset($sobres[$operacion]);

        return $sobres;
    }
}
