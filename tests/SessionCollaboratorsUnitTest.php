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

namespace Milpa\Agent\Tests;

use Milpa\Agent\ArtifactIdentity;
use Milpa\Agent\ArtifactWorkState;
use Milpa\Agent\Evidence;
use Milpa\Agent\SessionEvent;
use Milpa\Agent\SessionGovernanceWriter;
use Milpa\Agent\SessionReads;
use Milpa\Agent\SessionStore;
use Milpa\Agent\SessionTodoWriter;
use Milpa\Agent\Todo;
use Milpa\Agent\TodoStatus;
use Milpa\EventStore\Event;
use Milpa\EventStore\InMemoryEventStore;
use PHPUnit\Framework\TestCase;

/**
 * Direct unit coverage for collaborators extracted from SessionFacts and SessionStore.
 */
final class SessionCollaboratorsUnitTest extends TestCase
{
    public function testArtifactIdentityMatchesQualifiedAndBareSpellings(): void
    {
        self::assertTrue(ArtifactIdentity::valuesNameSame('src/Plugins/Blog/Post.php', 'Blog/Post.php'));
        self::assertTrue(ArtifactIdentity::valuesNameSame('App\\Plugins\\Blog\\Post', 'Post'));
        self::assertFalse(ArtifactIdentity::valuesNameSame('src/Plugins/Blog/Post.php', 'App\\Other\\Post.php'));
        self::assertSame(['class' => 'App\\Post'], ArtifactIdentity::targetArguments(['class' => 'App\\Post', 'content' => 'ignored']));
        self::assertTrue(ArtifactIdentity::textNamesAny('Implement Post entity', [['kind' => 'class', 'value' => 'App\\Post']]));
        self::assertFalse(ArtifactIdentity::textNamesAny('Implement Postcard entity', [['kind' => 'class', 'value' => 'App\\Post']]));
    }

    public function testArtifactWorkStateDerivesPlannedMaterializedVerifiedAndSuperseded(): void
    {
        $events = [
            new Event(SessionStore::PREFIX . 's1', SessionEvent::TodoChanged->value, ['id' => 't1', 'text' => 'Build Post'], 1),
            new Event(SessionStore::PREFIX . 's1', SessionEvent::ToolCalled->value, [
                'tool' => 'implement',
                'arguments' => ['class' => 'App\\Post'],
                'result' => json_encode(['ok' => true, 'class' => 'App\\Post', 'verified' => 'lint+tests']),
                'ok' => true,
                'mutating' => true,
            ], 2),
        ];

        $verified = ArtifactWorkState::forArtifact($events, 'Post');
        self::assertNotNull($verified);
        self::assertSame('verified', $verified['state']);
        self::assertSame(['state' => 'verified', 'artifact' => 'App\\Post'], ArtifactWorkState::forTodo($events, 't1'));

        $events[] = new Event(SessionStore::PREFIX . 's1', SessionEvent::ToolCalled->value, [
            'tool' => 'edit',
            'arguments' => ['class' => 'App\\Post'],
            'result' => json_encode(['ok' => true, 'class' => 'App\\Post']),
            'ok' => true,
            'mutating' => true,
        ], 3);
        $superseded = ArtifactWorkState::forArtifact($events, 'Post');
        self::assertNotNull($superseded);
        self::assertSame('superseded', $superseded['state']);
    }

    public function testSessionTodoAndGovernanceWritersEnforceFailClosedValidation(): void
    {
        $events = new InMemoryEventStore();
        $store = new SessionStore($events);
        $store->start('s1', 'goal');
        $store->start('s2', 'child');

        $todoWriter = new SessionTodoWriter($events, new SessionReads($events));
        $todoWriter->setTodo('s1', new Todo('t1', 'Task 1', TodoStatus::Pending));
        $todoWriter->completeTodo('s1', 't1', Evidence::testPassed('ev1', 'phpunit'));
        self::assertCount(1, $todoWriter->evidenceFor('s1', 't1'));

        $todoWriter->setTodo('s1', new Todo('t2', 'Task 2', TodoStatus::InProgress));
        self::assertSame(1, $todoWriter->transferOpenTodos('s1', 's2'));
        self::assertCount(1, $todoWriter->openTodos('s2'));

        $gov = new SessionGovernanceWriter($events);
        $this->expectException(\InvalidArgumentException::class);
        $gov->recordRunTermination('s1', ['reason' => '']);
    }
}
