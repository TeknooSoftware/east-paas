<?php

declare(strict_types=1);

/*
 * East Paas.
 *
 * LICENSE
 *
 * This source file is subject to the 3-Clause BSD license
 * it is available in LICENSE file at the root of this package
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to richard@teknoo.software so we can send you a copy immediately.
 *
 *
 * @copyright   Copyright (c) EIRL Richard Déloge (https://deloge.io - richard@deloge.io)
 * @copyright   Copyright (c) SASU Teknoo Software (https://teknoo.software - contact@teknoo.software)
 *
 * @link        https://teknoo.software/east-collection/paas Project website
 *
 * @license     http://teknoo.software/license/bsd-3         3-Clause BSD License
 * @author      Richard Déloge <richard@teknoo.software>
 */

namespace Teknoo\Tests\East\Paas\Infrastructures\Kubernetes\Transcriber;

use DomainException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Teknoo\East\Foundation\Time\SleepServiceInterface;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Container;
use Teknoo\East\Paas\Compilation\CompiledDeployment\HealthCheck;
use Teknoo\East\Paas\Compilation\CompiledDeployment\HealthCheckType;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Image\Image;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Job as CDJob;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Job\ScheduleOptions;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Job\SuccessCondition;
use Teknoo\East\Paas\Compilation\CompiledDeployment\MapReference;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Pod;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Resource;
use Teknoo\East\Paas\Compilation\CompiledDeployment\ResourceSet;
use Teknoo\East\Paas\Compilation\CompiledDeployment\SecretReference;
use Teknoo\East\Paas\Compilation\CompiledDeployment\UpgradeStrategy;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Value\DefaultsBag;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Value\Reference;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Volume\MapVolume;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Volume\PersistentVolume;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Volume\SecretVolume;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Volume\Volume;
use Teknoo\East\Paas\Contracts\Compilation\CompiledDeploymentInterface;
use Teknoo\East\Paas\Infrastructures\Kubernetes\Exception\DeletionTimeoutException;
use Teknoo\East\Paas\Infrastructures\Kubernetes\Exception\InvalidArgumentException;
use Teknoo\East\Paas\Infrastructures\Kubernetes\Transcriber\CronJobTranscriber;
use Teknoo\Kubernetes\Client as KubeClient;
use Teknoo\Kubernetes\Model\CronJob;
use Teknoo\Kubernetes\Model\DeleteOptions;
use Teknoo\Kubernetes\Repository\CronJobRepository;
use Teknoo\Kubernetes\Repository\DeploymentRepository;
use Teknoo\Recipe\Promise\PromiseInterface;
use Throwable;

use function array_keys;

/**
 * @license     http://teknoo.software/license/bsd-3         3-Clause BSD License
 * @author      Richard Déloge <richard@teknoo.software>
 */
#[CoversClass(CronJobTranscriber::class)]
class CronJobTranscriberTest extends TestCase
{
    public function buildTranscriber(): CronJobTranscriber
    {
        return new CronJobTranscriber();
    }

    public function testSetSleepService(): void
    {
        $this->assertInstanceOf(CronJobTranscriber::class, $this->buildTranscriber()->setSleepService($this->createStub(SleepServiceInterface::class)));
    }

    public function testRun(): void
    {
        $kubeClient = $this->createMock(KubeClient::class);
        $cd = $this->createMock(CompiledDeploymentInterface::class);

        $cd->expects($this->once())
            ->method('foreachJob')
            ->willReturnCallback(function (callable $callback) use ($cd): MockObject|Stub {
                $image1 = new Image('foo', '/foo', true, '7.4', ['foo' => 'bar']);
                $image1 = $image1->withRegistry('repository.teknoo.run');
                $image2 = new Image('bar', '/bar', true, '7.4', []);
                $image2 = $image2->withRegistry('repository.teknoo.run');

                $volume1 = new Volume('foo1', ['foo' => 'bar'], '/foo', '/mount');
                $volume2 = new Volume('bar1', ['bar' => 'foo'], '/bar', '/mount');

                $c1 = new Container(
                    'c1',
                    'foo',
                    '7.4',
                    [80],
                    ['foo' => $volume1->import('/foo')],
                    ['foo' => 'bar', 'bar' => 'foo'],
                    new HealthCheck(
                        initialDelay: 10,
                        period: 30,
                        type: HealthCheckType::Command,
                        command: ['ps', 'aux', 'php'],
                        path: null,
                        port: null,
                        isSecure: null,
                        successThreshold: 4,
                        failureThreshold: 7,
                    ),
                    new ResourceSet(),
                );
                $c2 = new Container(
                    'c2',
                    'bar',
                    '7.4',
                    [80],
                    [
                        'bar' => $volume2->import('/bar'),
                        'data' => new PersistentVolume('data', 'bar'),
                        'vault' => new SecretVolume('vault', '/secret', 'bar'),
                        'map' => new MapVolume('map', '/map', 'bar'),
                    ],
                    [
                        'foo' => 'bar',
                        'secret' => new SecretReference('foo', 'bar'),
                        'map' => new MapReference('foo', 'bar'),
                        'secret2' => new SecretReference('foo', null, true),
                        'map2' => new MapReference('foo', null, true),
                    ],
                    new HealthCheck(
                        initialDelay: 10,
                        period: 30,
                        type: HealthCheckType::Http,
                        command: null,
                        path: '/status',
                        port: 8080,
                        isSecure: true,
                        successThreshold: 3,
                        failureThreshold: 6,
                    ),
                    new ResourceSet([
                        new Resource('cpu', '100m', '200m'),
                        new Resource('cpu', '100m', '200m'),
                    ]),
                );
                $c3 = new Container(
                    'c3',
                    'alpine',
                    '3.16',
                    [8080],
                    [],
                    ['foo' => 'bar', 'bar' => 'foo'],
                    null,
                    new ResourceSet(),
                );
                $c4 = new Container(
                    'c4',
                    'alpine',
                    '3.16',
                    [8080],
                    [],
                    [],
                    new HealthCheck(
                        initialDelay: 10,
                        period: 30,
                        type: HealthCheckType::Tcp,
                        command: null,
                        path: null,
                        port: 8080,
                        isSecure: null,
                        successThreshold: 1,
                        failureThreshold: 2,
                    ),
                    new ResourceSet(),
                );

                $pod1 = new Pod('p1', 1, [$c1]);
                $pod2 = new Pod(
                    'p2',
                    1,
                    [$c2, $c3, $c4],
                    upgradeStrategy: UpgradeStrategy::Recreate,
                    fsGroup: 1000,
                    requires: ['x86_64', 'avx'],
                    isStateless: true,
                );
                $pod3 = new Pod(
                    'p2',
                    1,
                    [$c2, $c3, $c4],
                    upgradeStrategy: UpgradeStrategy::Recreate,
                    fsGroup: 1000,
                    requires: ['x86_64', 'avx'],
                    isStateless: false,
                );

                $job1 = new CDJob(
                    name: 'job1',
                    pods: [$pod1, $pod2],
                    completionsCount: 1,
                    isParallel: false,
                    completion: CDJob\CompletionMode::Common,
                    successCondition: null,
                    timeLimit: 10,
                    planning: CDJob\Planning::Scheduled,
                    planningSchedule: '*',
                );

                $job2 = new CDJob(
                    name: 'job2',
                    pods: [$pod3],
                    completionsCount: 2,
                    isParallel: true,
                    completion: CDJob\CompletionMode::Indexed,
                    successCondition: new SuccessCondition(
                        successExitCode: [0],
                        failureExistCode: [1],
                        containerName: 'c1',
                    ),
                    timeLimit: 10,
                    planning: CDJob\Planning::Scheduled,
                    planningSchedule: '*',
                );

                $job3 = new CDJob(
                    name: 'job2',
                    pods: [$pod3],
                    completionsCount: 2,
                    isParallel: true,
                    completion: CDJob\CompletionMode::Indexed,
                    successCondition: new SuccessCondition(
                        successExitCode: [0],
                        failureExistCode: [1],
                        containerName: 'c1',
                    ),
                    timeLimit: 10,
                    planning: CDJob\Planning::DuringDeployment,
                    planningSchedule: null,
                );

                $callback(
                    $job1,
                    [
                        'foo' => ['7.4' => $image1],
                        'bar' => ['7.4' => $image2]
                    ],
                    [
                        'foo' => $volume1,
                        'bar' => $volume2,
                        'data' => new PersistentVolume('data', 'bar'),
                        'vault' => new SecretVolume('vault', '/secret', 'bar'),
                        'map' => new MapVolume('bar', '/bar', 'bar'),
                    ],
                    'a-prefix',
                );
                $callback($job2, [], [], 'a-prefix', );
                $callback($job3, [], [], 'a-prefix', );
                return $cd;
            });

        $dRepo = $this->createMock(DeploymentRepository::class);

        $kubeClient->expects($this->atLeastOnce())
            ->method('setNamespace')
            ->with('default_namespace');

        $kubeClient
            ->method('__call')
            ->willReturnMap([
                ['cronJobs', [], $dRepo],
            ]);

        $dRepo
            ->method('setFieldSelector')
            ->willReturnSelf();


        $dRepo->expects($this->exactly(3))
            ->method('first')
            ->willReturnOnConsecutiveCalls(
                null,
                new CronJob(['metadata' => ['name' => 'foo']]),
                null,
            );

        $dRepo->expects($this->exactly(3))
            ->method('exists')
            ->willReturnOnConsecutiveCalls(false, true, true);

        $dRepo->expects($this->exactly(2))
            ->method('delete');

        $dRepo->expects($this->exactly(3))
            ->method('apply')
            ->willReturn(['foo']);

        $promise = $this->createMock(PromiseInterface::class);
        $count = 0;
        $promise->expects($this->exactly(2))
            ->method('success')
            ->willReturnCallback(
                function ($result) use (&$count, $promise): MockObject|Stub {
                    if ($count++ === 0) {
                        $this->assertEquals([['foo'],['foo']], $result);
                    } else {
                        $this->assertEquals([['foo']], $result);
                    }

                    return $promise;
                }
            );
        $promise->method('fail')->willReturnCallback(fn (Throwable $e): \Teknoo\Recipe\Promise\PromiseInterface => throw $e);

        $this->assertInstanceOf(CronJobTranscriber::class, $this->buildTranscriber()->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        ));
    }


    public function testRunWithOciRegistryConfigName(): void
    {
        $kubeClient = $this->createMock(KubeClient::class);
        $cd = $this->createMock(CompiledDeploymentInterface::class);

        $cd->expects($this->once())
            ->method('foreachJob')
            ->willReturnCallback(function (callable $callback) use ($cd): MockObject|Stub {
                $image1 = new Image('foo', '/foo', true, '7.4', ['foo' => 'bar']);
                $image1 = $image1->withRegistry('repository.teknoo.run');
                $image2 = new Image('bar', '/bar', true, '7.4', []);
                $image2 = $image2->withRegistry('repository.teknoo.run');

                $volume1 = new Volume('foo1', ['foo' => 'bar'], '/foo', '/mount');
                $volume2 = new Volume('bar1', ['bar' => 'foo'], '/bar', '/mount');

                $c1 = new Container(
                    'c1',
                    'foo',
                    '7.4',
                    [80],
                    ['foo' => $volume1->import('/foo')],
                    ['foo' => 'bar', 'bar' => 'foo'],
                    new HealthCheck(
                        initialDelay: 10,
                        period: 30,
                        type: HealthCheckType::Command,
                        command: ['ps', 'aux', 'php'],
                        path: null,
                        port: null,
                        isSecure: null,
                        successThreshold: 2,
                        failureThreshold: 5,
                    ),
                    new ResourceSet([
                        new Resource('cpu', '100m', '200m'),
                        new Resource('cpu', '100m', '200m'),
                    ]),
                );
                $c2 = new Container(
                    'c2',
                    'bar',
                    '7.4',
                    [80],
                    [
                        'bar' => $volume2->import('/bar'),
                        'data' => new PersistentVolume('data', 'bar'),
                        'vault' => new SecretVolume('vault', '/secret', 'bar'),
                        'map' => new MapVolume('map', '/secret', 'bar'),
                    ],
                    [
                        'foo' => 'bar',
                        'secret' => new SecretReference('foo', 'bar'),
                        'map' => new MapReference('foo', 'bar'),
                        'secret2' => new SecretReference('foo', null, true),
                        'map2' => new MapReference('foo', null, true),
                    ],
                    new HealthCheck(
                        initialDelay: 10,
                        period: 30,
                        type: HealthCheckType::Http,
                        command: null,
                        path: '/status',
                        port: 8080,
                        isSecure: false,
                        successThreshold: 5,
                        failureThreshold: 3,
                    ),
                    new ResourceSet(),
                );
                $c3 = new Container(
                    'c4',
                    'alpine',
                    '3.16',
                    [8080],
                    [],
                    [],
                    new HealthCheck(
                        initialDelay: 10,
                        period: 30,
                        type: HealthCheckType::Tcp,
                        command: null,
                        path: null,
                        port: 8080,
                        isSecure: null,
                        successThreshold: 4,
                        failureThreshold: 1,
                    ),
                    new ResourceSet([
                        new Resource('cpu', '100m', '200m'),
                        new Resource('cpu', '100m', '200m'),
                    ]),
                );

                $pod1 = new Pod('p1', 1, [$c1], 'foo');
                $pod2 = new Pod('p2', 1, [$c2, $c3], fsGroup: 1000, requires: ['x86_64', 'avx'], );

                $job = new CDJob(
                    name: 'job1',
                    pods: [$pod1, $pod2],
                    completionsCount: 1,
                    isParallel: false,
                    completion: CDJob\CompletionMode::Common,
                    successCondition: null,
                    timeLimit: 10,
                    planning: CDJob\Planning::Scheduled,
                    planningSchedule: '*',
                );

                $callback(
                    $job,
                    [
                        'foo' => ['7.4' => $image1],
                        'bar' => ['7.4' => $image2]
                    ],
                    [
                        'foo' => $volume1,
                        'bar' => $volume2,
                        'data' => new PersistentVolume('data', 'bar'),
                        'vault' => new SecretVolume('vault', '/secret', 'bar'),
                    ],
                    'a-prefix',
                );

                return $cd;
            });

        $dRepo = $this->createMock(DeploymentRepository::class);

        $kubeClient->expects($this->atLeastOnce())
            ->method('setNamespace')
            ->with('default_namespace');

        $kubeClient
            ->method('__call')
            ->willReturnMap([
                ['cronJobs', [], $dRepo],
            ]);

        $dRepo
            ->method('setFieldSelector')
            ->willReturnSelf();

        $dRepo->expects($this->exactly(2))
            ->method('first')
            ->willReturnOnConsecutiveCalls(
                null,
                new CronJob(['metadata' => ['name' => 'foo']]),
            );

        $dRepo->expects($this->exactly(2))
            ->method('apply')
            ->willReturn(['foo']);

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->exactly(1))
            ->method('success')
            ->willReturnCallback(
                function ($result) use ($promise): MockObject|Stub {
                    $this->assertEquals([['foo'],['foo']], $result);

                    return $promise;
                }
            );
        $promise->method('fail')->willReturnCallback(fn (Throwable $e): \Teknoo\Recipe\Promise\PromiseInterface => throw $e);

        $this->assertInstanceOf(CronJobTranscriber::class, $this->buildTranscriber()->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        ));
    }


    public function testRunWithOciRegistryConfigNameAsReference(): void
    {
        $kubeClient = $this->createMock(KubeClient::class);
        $cd = $this->createMock(CompiledDeploymentInterface::class);

        $cd->expects($this->once())
            ->method('foreachJob')
            ->willReturnCallback(function (callable $callback) use ($cd): MockObject|Stub {
                $image1 = new Image('foo', '/foo', true, '7.4', ['foo' => 'bar']);
                $image1 = $image1->withRegistry('repository.teknoo.run');
                $image2 = new Image('bar', '/bar', true, '7.4', []);
                $image2 = $image2->withRegistry('repository.teknoo.run');

                $volume1 = new Volume('foo1', ['foo' => 'bar'], '/foo', '/mount');
                $volume2 = new Volume('bar1', ['bar' => 'foo'], '/bar', '/mount');

                $c1 = new Container(
                    'c1',
                    'foo',
                    '7.4',
                    [80],
                    ['foo' => $volume1->import('/foo')],
                    ['foo' => 'bar', 'bar' => 'foo'],
                    new HealthCheck(
                        initialDelay: 10,
                        period: 30,
                        type: HealthCheckType::Command,
                        command: ['ps', 'aux', 'php'],
                        path: null,
                        port: null,
                        isSecure: null,
                        successThreshold: 2,
                        failureThreshold: 5,
                    ),
                    new ResourceSet([
                        new Resource('cpu', '100m', '200m'),
                        new Resource('cpu', '100m', '200m'),
                    ]),
                );
                $c2 = new Container(
                    'c2',
                    'bar',
                    '7.4',
                    [80],
                    [
                        'bar' => $volume2->import('/bar'),
                        'data' => new PersistentVolume('data', 'bar'),
                        'vault' => new SecretVolume('vault', '/secret', 'bar'),
                        'map' => new MapVolume('map', '/secret', 'bar'),
                    ],
                    [
                        'foo' => 'bar',
                        'secret' => new SecretReference('foo', 'bar'),
                        'map' => new MapReference('foo', 'bar'),
                        'secret2' => new SecretReference('foo', null, true),
                        'map2' => new MapReference('foo', null, true),
                    ],
                    new HealthCheck(
                        initialDelay: 10,
                        period: 30,
                        type: HealthCheckType::Http,
                        command: null,
                        path: '/status',
                        port: 8080,
                        isSecure: false,
                        successThreshold: 5,
                        failureThreshold: 3,
                    ),
                    new ResourceSet(),
                );
                $c3 = new Container(
                    'c4',
                    'alpine',
                    '3.16',
                    [8080],
                    [],
                    [],
                    new HealthCheck(
                        initialDelay: 10,
                        period: 30,
                        type: HealthCheckType::Tcp,
                        command: null,
                        path: null,
                        port: 8080,
                        isSecure: null,
                        successThreshold: 4,
                        failureThreshold: 1,
                    ),
                    new ResourceSet([
                        new Resource('cpu', '100m', '200m'),
                        new Resource('cpu', '100m', '200m'),
                    ]),
                );

                $pod1 = new Pod('p1', 1, [$c1], new Reference('oci-registry-config-name'));
                $pod2 = new Pod('p2', 1, [$c2, $c3], fsGroup: 1000, requires: ['x86_64', 'avx'], );

                $job = new CDJob(
                    name: 'job1',
                    pods: [$pod1, $pod2],
                    completionsCount: 1,
                    isParallel: false,
                    completion: CDJob\CompletionMode::Common,
                    successCondition: null,
                    timeLimit: 10,
                    planning: CDJob\Planning::Scheduled,
                    planningSchedule: '*',
                );

                $callback(
                    $job,
                    [
                        'foo' => ['7.4' => $image1],
                        'bar' => ['7.4' => $image2]
                    ],
                    [
                        'foo' => $volume1,
                        'bar' => $volume2,
                        'data' => new PersistentVolume('data', 'bar'),
                        'vault' => new SecretVolume('vault', '/secret', 'bar'),
                    ],
                    'a-prefix',
                );

                return $cd;
            });

        $dRepo = $this->createMock(DeploymentRepository::class);

        $kubeClient->expects($this->atLeastOnce())
            ->method('setNamespace')
            ->with('default_namespace');

        $kubeClient
            ->method('__call')
            ->willReturnMap([
                ['cronJobs', [], $dRepo],
            ]);

        $dRepo
            ->method('setFieldSelector')
            ->willReturnSelf();

        $dRepo->expects($this->exactly(2))
            ->method('first')
            ->willReturnOnConsecutiveCalls(
                null,
                new CronJob(['metadata' => ['name' => 'foo']]),
            );

        $dRepo->expects($this->exactly(2))
            ->method('apply')
            ->willReturn(['foo']);

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->exactly(1))
            ->method('success')
            ->willReturnCallback(
                function ($result) use ($promise): MockObject|Stub {
                    $this->assertEquals([['foo'],['foo']], $result);

                    return $promise;
                }
            );
        $promise->method('fail')->willReturnCallback(fn (Throwable $e): \Teknoo\Recipe\Promise\PromiseInterface => throw $e);

        $this->assertInstanceOf(CronJobTranscriber::class, $this->buildTranscriber()->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        ));
    }

    public function testErrorOnFetching(): void
    {
        $kubeClient = $this->createMock(KubeClient::class);
        $cd = $this->createMock(CompiledDeploymentInterface::class);

        $cd->expects($this->once())
            ->method('foreachJob')
            ->willReturnCallback(function (callable $callback) use ($cd): MockObject|Stub {
                $image1 = new Image('foo', '/foo', true, '7.4', ['foo' => 'bar']);
                $image1 = $image1->withRegistry('repository.teknoo.run');
                $image2 = new Image('bar', '/bar', true, '7.4', []);
                $image2 = $image2->withRegistry('repository.teknoo.run');

                $volume1 = new Volume('foo1', ['foo' => 'bar'], '/foo', '/mount');
                $volume2 = new Volume('bar1', ['bar' => 'foo'], '/bar', '/mount');

                $c1 = new Container(
                    'c1',
                    'foo',
                    '7.4',
                    [80],
                    ['foo' => $volume1->import('/foo')],
                    [],
                    new HealthCheck(
                        initialDelay: 10,
                        period: 30,
                        type: HealthCheckType::Command,
                        command: ['ps', 'aux', 'php'],
                        path: null,
                        port: null,
                        isSecure: null,
                        successThreshold: 12,
                        failureThreshold: 23,
                    ),
                    new ResourceSet(),
                );
                $c2 = new Container(
                    'c2',
                    'bar',
                    '7.4',
                    [80],
                    ['bar' => $volume2->import('/bar')],
                    [],
                    new HealthCheck(
                        initialDelay: 10,
                        period: 30,
                        type: HealthCheckType::Http,
                        command: null,
                        path: '/status',
                        port: 8080,
                        isSecure: true,
                        successThreshold: 1,
                        failureThreshold: 2,
                    ),
                    new ResourceSet(),
                );
                $c3 = new Container(
                    'c4',
                    'alpine',
                    '3.16',
                    [8080],
                    [],
                    [],
                    new HealthCheck(
                        initialDelay: 10,
                        period: 30,
                        type: HealthCheckType::Tcp,
                        command: null,
                        path: null,
                        port: 8080,
                        isSecure: null,
                        successThreshold: 1,
                        failureThreshold: 2,
                    ),
                    new ResourceSet(),
                );

                $pod1 = new Pod('p1', 1, [$c1]);
                $pod2 = new Pod('p2', 1, [$c2, $c3], upgradeStrategy: UpgradeStrategy::RollingUpgrade, fsGroup: 1000);

                $job = new CDJob(
                    name: 'job1',
                    pods: [$pod1, $pod2],
                    completionsCount: 1,
                    isParallel: false,
                    completion: CDJob\CompletionMode::Common,
                    successCondition: null,
                    timeLimit: 10,
                    planning: CDJob\Planning::Scheduled,
                    planningSchedule: '*',
                );

                $callback(
                    $job,
                    [
                        'foo' => ['7.4' => $image1],
                        'bar' => ['7.4' => $image2]
                    ],
                    [
                        'foo' => $volume1,
                        'bar' => $volume2,
                    ],
                    'a-prefix',
                );

                $callback(
                    $job,
                    [
                        'foo' => ['7.4' => $image1],
                        'bar' => ['7.4' => $image2]
                    ],
                    [
                        'foo' => $volume1,
                        'bar' => $volume2,
                    ],
                    'a-prefix',
                );
                return $cd;
            });

        $repo = $this->createMock(DeploymentRepository::class);
        $kubeClient
            ->expects($this->atLeastOnce())
            ->method('__call')
            ->with('cronJobs')
            ->willReturn($repo);

        $repo
            ->method('setFieldSelector')
            ->willReturnSelf();

        $call = 0;
        $repo->expects($this->exactly(3))
            ->method('first')
            ->willReturnCallback(
                function () use (&$call): null {
                    if (0 === $call) {
                        ++$call;
                        throw new DomainException('foo');
                    }

                    return null;
                },
            );

        $repo->expects($this->exactly(2))
            ->method('apply')
            ->willReturn(['foo']);

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->exactly(1))
            ->method('success')
            ->willReturnCallback(
                function ($result) use ($promise): MockObject|Stub {
                    $this->assertEquals([['foo'],['foo']], $result);

                    return $promise;
                }
            );
        $promise->expects($this->once())->method('fail');

        $this->assertInstanceOf(CronJobTranscriber::class, $this->buildTranscriber()->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        ));
    }

    public function testError(): void
    {
        $kubeClient = $this->createMock(KubeClient::class);
        $cd = $this->createMock(CompiledDeploymentInterface::class);

        $cd->expects($this->once())
            ->method('foreachJob')
            ->willReturnCallback(function (callable $callback) use ($cd): MockObject|Stub {
                $image1 = new Image('foo', '/foo', true, '7.4', ['foo' => 'bar']);
                $image1 = $image1->withRegistry('repository.teknoo.run');
                $image2 = new Image('bar', '/bar', true, '7.4', []);
                $image2 = $image2->withRegistry('repository.teknoo.run');

                $volume1 = new Volume('foo1', ['foo' => 'bar'], '/foo', '/mount');
                $volume2 = new Volume('bar1', ['bar' => 'foo'], '/bar', '/mount');

                $c1 = new Container(
                    'c1',
                    'foo',
                    '7.4',
                    [80],
                    ['foo' => $volume1->import('/foo')],
                    [],
                    new HealthCheck(
                        initialDelay: 10,
                        period: 30,
                        type: HealthCheckType::Command,
                        command: ['ps', 'aux', 'php'],
                        path: null,
                        port: null,
                        isSecure: null,
                        successThreshold: 1,
                        failureThreshold: 2,
                    ),
                    new ResourceSet(),
                );
                $c2 = new Container(
                    'c2',
                    'bar',
                    '7.4',
                    [80],
                    ['bar' => $volume2->import('/bar')],
                    [],
                    new HealthCheck(
                        initialDelay: 10,
                        period: 30,
                        type: HealthCheckType::Http,
                        command: null,
                        path: '/status',
                        port: 8080,
                        isSecure: false,
                        successThreshold: 1,
                        failureThreshold: 2,
                    ),
                    new ResourceSet(),
                );

                $pod1 = new Pod('p1', 1, [$c1]);
                $pod2 = new Pod('p2', 1, [$c2], fsGroup: 1000, requires: ['x86_64', 'avx'], );

                $job = new CDJob(
                    name: 'job1',
                    pods: [$pod1, $pod2],
                    completionsCount: 1,
                    isParallel: false,
                    completion: CDJob\CompletionMode::Common,
                    successCondition: null,
                    timeLimit: 10,
                    planning: CDJob\Planning::Scheduled,
                    planningSchedule: '*',
                );

                $callback(
                    $job,
                    [
                        'foo' => ['7.4' => $image1],
                        'bar' => ['7.4' => $image2]
                    ],
                    [
                        'foo' => $volume1,
                        'bar' => $volume2,
                    ],
                    'a-prefix',
                );

                $callback(
                    $job,
                    [
                        'foo' => ['7.4' => $image1],
                        'bar' => ['7.4' => $image2]
                    ],
                    [
                        'foo' => $volume1,
                        'bar' => $volume2,
                    ],
                    'a-prefix',
                );

                return $cd;
            });

        $repo = $this->createMock(DeploymentRepository::class);
        $kubeClient
            ->expects($this->atLeastOnce())
            ->method('__call')
            ->with('cronJobs')
            ->willReturn($repo);

        $repo
            ->method('setFieldSelector')
            ->willReturnSelf();

        $repo->expects($this->exactly(3))
            ->method('first')
            ->willReturnOnConsecutiveCalls(
                null,
                null,
                new CronJob(['metadata' => ['name' => 'foo']]),
            );

        $call = 0;
        $repo->expects($this->exactly(3))
            ->method('apply')
            ->willReturnCallback(
                function () use (&$call): array {
                    if (0 === $call) {
                        ++$call;
                        throw new DomainException('foo');
                    }

                    return ['foo'];
                },
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->exactly(1))
            ->method('success')
            ->willReturnCallback(
                function ($result) use ($promise): MockObject|Stub {
                    $this->assertEquals([['foo'],['foo']], $result);

                    return $promise;
                }
            );
        $promise->expects($this->once())->method('fail');

        $this->assertInstanceOf(CronJobTranscriber::class, $this->buildTranscriber()->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        ));
    }

    public function testRunWithVolumesSharedBetweenContainers(): void
    {
        $kubeClient = $this->createMock(KubeClient::class);
        $cd = $this->createMock(CompiledDeploymentInterface::class);

        $data = new PersistentVolume('data', '/var/lib/mysql', 'demo-data');
        $tls = new SecretVolume('tls', '/etc/tls', 'demo-certs');

        $cd->expects($this->once())
            ->method('foreachJob')
            ->willReturnCallback(function (callable $callback) use ($cd, $data, $tls): MockObject {
                $c1 = new Container(
                    'dump',
                    'registry.hub.docker.com/library/mariadb',
                    '11',
                    [],
                    ['data' => $data, 'tls' => $tls],
                    [],
                    null,
                    new ResourceSet(),
                );

                $c2 = new Container(
                    'upload',
                    'registry.hub.docker.com/library/rclone',
                    '1',
                    [],
                    ['data' => $data],
                    [],
                    null,
                    new ResourceSet(),
                );

                $job = new CDJob(
                    name: 'backup',
                    pods: [new Pod('dump', 1, [$c1, $c2])],
                    planning: CDJob\Planning::Scheduled,
                    planningSchedule: '17 3 * * *',
                );

                $callback(
                    $job,
                    [],
                    ['dump_data' => $data, 'dump_tls' => $tls, 'upload_data' => $data],
                    'a-prefix',
                );

                return $cd;
            });

        $kubeClient->expects($this->atLeastOnce())->method('setNamespace')->with('default_namespace');
        $repo = $this->createMock(DeploymentRepository::class);
        $kubeClient->method('__call')->willReturnMap([['cronJobs', [], $repo]]);
        $repo->method('setFieldSelector')->willReturnSelf();
        $repo->method('first')->willReturn(null);
        $repo->method('exists')->willReturn(false);

        $capturedSpec = null;
        $repo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (CronJob $model) use (&$capturedSpec): array {
                    $capturedSpec = $model->toArray()['spec']['jobTemplate']['spec']['template']['spec'];
                    return ['foo'];
                }
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success');
        $promise->expects($this->never())->method('fail');

        $transcriber = new CronJobTranscriber('paas.east.teknoo.net', '1.36');
        $transcriber->setSleepService($this->createStub(SleepServiceInterface::class));
        $this->assertInstanceOf(CronJobTranscriber::class, $transcriber->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        ));

        $this->assertIsArray($capturedSpec);
        $this->assertSame(
            [
                [
                    'name' => 'data-volume',
                    'persistentVolumeClaim' => [
                        'claimName' => 'a-prefix-data',
                    ],
                ],
                [
                    'name' => 'tls-volume',
                    'secret' => [
                        'secretName' => 'a-prefix-demo-certs-secret',
                    ],
                ],
            ],
            $capturedSpec['volumes'],
        );
    }

    /**
     * @return array{0: list<string>, 1: array<string, mixed>} names passed to `exists()` and the applied CronJob
     */
    private function runJob(CDJob $job): array
    {
        $kubeClient = $this->createMock(KubeClient::class);
        $cd = $this->createMock(CompiledDeploymentInterface::class);

        $cd->expects($this->once())
            ->method('foreachJob')
            ->willReturnCallback(function (callable $callback) use ($cd, $job): MockObject {
                $callback($job, [], [], 'a-prefix');

                return $cd;
            });

        $existsNames = [];
        $manifest = [];
        $kubeClient->expects($this->atLeastOnce())->method('setNamespace')->with('default_namespace');
        $repo = $this->createMock(DeploymentRepository::class);
        $kubeClient->method('__call')->willReturnMap([['cronJobs', [], $repo]]);
        $repo->method('setFieldSelector')->willReturnSelf();
        $repo->method('first')->willReturn(null);
        $repo->expects($this->once())
            ->method('exists')
            ->willReturnCallback(
                function (string $name) use (&$existsNames): bool {
                    $existsNames[] = $name;
                    return false;
                }
            );

        $repo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (CronJob $model) use (&$manifest): array {
                    $manifest = $model->toArray();
                    return ['foo'];
                }
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success');
        $promise->expects($this->never())->method('fail');

        $transcriber = new CronJobTranscriber('paas.east.teknoo.net', '1.36');
        $transcriber->setSleepService($this->createStub(SleepServiceInterface::class));
        $transcriber->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        );

        return [$existsNames, $manifest];
    }

    private function buildScheduledJob(
        string $jobName = 'backup',
        string $podName = 'dump',
        ?ScheduleOptions $scheduleOptions = null,
    ): CDJob {
        return new CDJob(
            name: $jobName,
            pods: [
                new Pod(
                    $podName,
                    1,
                    [new Container('dump', 'registry.hub.docker.com/library/mariadb', '11')],
                ),
            ],
            planning: CDJob\Planning::Scheduled,
            planningSchedule: '17 3 * * *',
            scheduleOptions: $scheduleOptions,
        );
    }

    /**
     * @return list<string> names passed to `exists()` and names of applied CronJobs
     */
    private function runWithNames(string $jobName, string $podName): array
    {
        [$existsNames, $manifest] = $this->runJob($this->buildScheduledJob($jobName, $podName));

        return [...$existsNames, $manifest['metadata']['name']];
    }

    public function testRunWithoutScheduleOptions(): void
    {
        [, $manifest] = $this->runJob($this->buildScheduledJob());

        $this->assertSame(['schedule', 'jobTemplate'], array_keys($manifest['spec']));
    }

    public function testRunWithScheduleOptions(): void
    {
        [, $manifest] = $this->runJob(
            $this->buildScheduledJob(
                scheduleOptions: new ScheduleOptions(
                    timeZone: 'Europe/Paris',
                    concurrency: CDJob\ConcurrencyPolicy::Forbid,
                    startingDeadline: 300,
                    successfulHistory: 3,
                    failedHistory: 0,
                    suspend: false,
                ),
            ),
        );

        $spec = $manifest['spec'];
        unset($spec['jobTemplate']);
        $this->assertSame(
            [
                'schedule' => '17 3 * * *',
                'timeZone' => 'Europe/Paris',
                'concurrencyPolicy' => 'Forbid',
                'startingDeadlineSeconds' => 300,
                'successfulJobsHistoryLimit' => 3,
                'failedJobsHistoryLimit' => 0,
                'suspend' => false,
            ],
            $spec,
        );
        $this->assertSame('jobTemplate', array_key_last($manifest['spec']));
    }

    public function testRunWithPartialScheduleOptions(): void
    {
        foreach (
            [
                [CDJob\ConcurrencyPolicy::Allow, 'Allow'],
                [CDJob\ConcurrencyPolicy::Replace, 'Replace'],
            ] as [$policy, $expected]
        ) {
            [, $manifest] = $this->runJob(
                $this->buildScheduledJob(
                    scheduleOptions: new ScheduleOptions(concurrency: $policy, suspend: true),
                ),
            );

            $spec = $manifest['spec'];
            unset($spec['jobTemplate']);
            $this->assertSame(
                [
                    'schedule' => '17 3 * * *',
                    'concurrencyPolicy' => $expected,
                    'suspend' => true,
                ],
                $spec,
            );
        }
    }

    public function testRunWithShortNameKeepsTheName(): void
    {
        $this->assertSame(
            ['a-prefix-backup-dump-cronjob', 'a-prefix-backup-dump-cronjob'],
            $this->runWithNames('backup', 'dump'),
        );
    }

    public function testRunWithLongNameBoundsTheName(): void
    {
        //71 characters before the `-cronjob` suffix, Kubernetes limits the name of a CronJob to 52 characters
        $names = $this->runWithNames('nightly-database-backup-of-the-production-cluster', 'mariadb-dump');

        $this->assertSame(
            ['a-prefix-nightly-database-backup-of-th-dba77-cronjob', 'a-prefix-nightly-database-backup-of-th-dba77-cronjob'],
            $names,
        );
        $this->assertSame(52, strlen($names[0]));

        $this->assertSame(
            $names,
            $this->runWithNames('nightly-database-backup-of-the-production-cluster', 'mariadb-dump'),
        );
    }

    /**
     * @return array{0: list<array<string, string>>, 1: array<string, mixed>} field selectors used to find the
     *     previous CronJob and the applied CronJob
     */
    private function runWithPrefix(CDJob $job, string $prefix): array
    {
        $kubeClient = $this->createMock(KubeClient::class);
        $cd = $this->createMock(CompiledDeploymentInterface::class);

        $cd->expects($this->once())
            ->method('foreachJob')
            ->willReturnCallback(function (callable $callback) use ($cd, $job, $prefix): MockObject {
                $callback($job, [], [], $prefix);

                return $cd;
            });

        $selectors = [];
        $manifest = [];
        $repo = $this->createMock(DeploymentRepository::class);
        $kubeClient->expects($this->atLeastOnce())->method('setNamespace')->with('default_namespace');
        $kubeClient->method('__call')->willReturnMap([['cronJobs', [], $repo]]);
        $repo->expects($this->once())
            ->method('setFieldSelector')
            ->willReturnCallback(
                function (array $selector) use (&$selectors, $repo): DeploymentRepository {
                    $selectors[] = $selector;
                    return $repo;
                }
            );
        $repo->method('first')->willReturn(null);
        $repo->method('exists')->willReturn(false);
        $repo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (CronJob $model) use (&$manifest): array {
                    $manifest = $model->toArray();
                    return ['foo'];
                }
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success');
        $promise->expects($this->never())->method('fail');

        $transcriber = new CronJobTranscriber('paas.east.teknoo.net', '1.36');
        $transcriber->setSleepService($this->createStub(SleepServiceInterface::class));
        $transcriber->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        );

        return [$selectors, $manifest];
    }

    public function testRunWithShortNameKeepsTheLabelAndFindsThePreviousCronJobByItsName(): void
    {
        [$selectors, $manifest] = $this->runWithPrefix($this->buildScheduledJob('backup', 'dump'), 'a-prefix');

        $this->assertSame([['metadata.name' => 'a-prefix-backup-dump-cronjob']], $selectors);
        $this->assertSame(['name' => 'a-prefix-backup'], $manifest['metadata']['labels']);
    }

    public function testRunWithLongPrefixBoundsTheLabel(): void
    {
        //71 characters, Kubernetes limits the value of a label to 63 characters
        [$selectors, $manifest] = $this->runWithPrefix(
            $this->buildScheduledJob('nightly-database-backup', 'dump'),
            'a-customer-project-deployed-on-a-shared-cluster',
        );

        //The previous CronJob is selected on its name, already bounded to 52 characters
        $this->assertSame([['metadata.name' => 'a-customer-project-deployed-on-a-share-20a36-cronjob']], $selectors);
        $this->assertSame('a-customer-project-deployed-on-a-share-20a36-cronjob', $manifest['metadata']['name']);
        $this->assertSame(
            ['name' => 'a-customer-project-deployed-on-a-shared-cluster-nightly-d-10b01'],
            $manifest['metadata']['labels'],
        );
        $this->assertSame(63, strlen($manifest['metadata']['labels']['name']));
    }

    private function buildScheduledJobWithPods(string $jobName, string ...$podNames): CDJob
    {
        return new CDJob(
            name: $jobName,
            pods: array_map(
                static fn (string $podName): Pod => new Pod(
                    $podName,
                    1,
                    [new Container('dump', 'registry.hub.docker.com/library/mariadb', '11')],
                ),
                $podNames,
            ),
            planning: CDJob\Planning::Scheduled,
            planningSchedule: '17 3 * * *',
        );
    }

    /**
     * Deploys the job with the real repository of the client, on a Kubernetes API keeping its objects between
     * deployments
     *
     * @return array<string, string> versions of the applied CronJobs, by names
     */
    private function deployOn(InMemoryKubernetesApi $api, CDJob $job, string $prefix = 'a-prefix'): array
    {
        $kubeClient = $this->createMock(KubeClient::class);
        $kubeClient->expects($this->atLeastOnce())->method('setNamespace')->with('default_namespace');
        $kubeClient->method('__call')->willReturnMap([['cronJobs', [], new CronJobRepository($kubeClient)]]);
        $kubeClient->method('sendRequest')->willReturnCallback($api);

        $cd = $this->createMock(CompiledDeploymentInterface::class);
        $cd->expects($this->once())
            ->method('foreachJob')
            ->willReturnCallback(function (callable $callback) use ($cd, $job, $prefix): MockObject {
                $callback($job, [], [], $prefix);

                return $cd;
            });

        $versions = [];
        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())
            ->method('success')
            ->willReturnCallback(
                function (array $results) use (&$versions, $promise): PromiseInterface {
                    foreach ($results as $result) {
                        $versions[$result['metadata']['name']] =
                            $result['metadata']['annotations']['teknoo.east.paas.version'];
                    }

                    return $promise;
                }
            );
        $promise->method('fail')->willReturnCallback(fn (Throwable $e): PromiseInterface => throw $e);

        $transcriber = new CronJobTranscriber();
        $transcriber->setSleepService($this->createStub(SleepServiceInterface::class));
        $transcriber->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        );

        return $versions;
    }

    public function testFirstDeploymentOfACronJobIsTheVersionOne(): void
    {
        $this->assertSame(
            ['a-prefix-backup-dump-cronjob' => 'v1'],
            $this->deployOn(new InMemoryKubernetesApi(), $this->buildScheduledJobWithPods('backup', 'dump')),
        );
    }

    public function testNextDeploymentsOfACronJobFindThePreviousCronJob(): void
    {
        $api = new InMemoryKubernetesApi();
        $job = $this->buildScheduledJobWithPods('backup', 'dump');

        $this->assertSame(['a-prefix-backup-dump-cronjob' => 'v1'], $this->deployOn($api, $job));
        $this->assertSame(['a-prefix-backup-dump-cronjob' => 'v2'], $this->deployOn($api, $job));
        $this->assertSame(['a-prefix-backup-dump-cronjob' => 'v3'], $this->deployOn($api, $job));

        //The labels of the CronJob are unchanged
        $this->assertSame(
            ['name' => 'a-prefix-backup'],
            $api->get('a-prefix-backup-dump-cronjob')['metadata']['labels'],
        );
    }

    public function testPodsOfACronJobDoNotSeeTheVersionOfEachOther(): void
    {
        //CronJobs of previous deployments, all the pods of a same job have the same label `name`
        $api = new InMemoryKubernetesApi();
        foreach (['files' => 'v5', 'dump' => 'v2'] as $podName => $version) {
            $api->add([
                'metadata' => [
                    'name' => "a-prefix-backup-{$podName}-cronjob",
                    'labels' => ['name' => 'a-prefix-backup'],
                    'annotations' => ['teknoo.east.paas.version' => $version],
                ],
            ]);
        }

        $this->assertSame(
            [
                'a-prefix-backup-dump-cronjob' => 'v3',
                'a-prefix-backup-files-cronjob' => 'v6',
            ],
            $this->deployOn($api, $this->buildScheduledJobWithPods('backup', 'dump', 'files')),
        );
    }

    public function testNextDeploymentsOfACronJobWithALongNameFindThePreviousCronJob(): void
    {
        $api = new InMemoryKubernetesApi();
        $job = $this->buildScheduledJobWithPods('nightly-database-backup', 'dump');
        $prefix = 'a-customer-project-deployed-on-a-shared-cluster';
        //The name of the CronJob is bounded to 52 characters
        $name = 'a-customer-project-deployed-on-a-share-20a36-cronjob';

        $this->assertSame([$name => 'v1'], $this->deployOn($api, $job, $prefix));
        $this->assertSame([$name => 'v2'], $this->deployOn($api, $job, $prefix));

        //The label of the CronJob is still bounded
        $this->assertSame(
            ['name' => 'a-customer-project-deployed-on-a-shared-cluster-nightly-d-10b01'],
            $api->get($name)['metadata']['labels'],
        );
    }

    private function buildCDForVersionLevel(CompiledDeploymentInterface $cd): void
    {
        $cd->expects($this->once())
            ->method('foreachJob')
            ->willReturnCallback(function (callable $callback) use ($cd): MockObject {
                $image1 = new Image('foo', '/foo', true, '7.4', []);
                $image1 = $image1->withRegistry('repository.teknoo.run');
                $volume1 = new Volume('foo1', ['foo' => 'bar'], '/foo', '/mount');
                $volume1 = $volume1->withRegistry('repository.teknoo.run');

                $c1 = new Container(
                    'c1',
                    'foo',
                    '7.4',
                    [80],
                    ['foo' => $volume1->import('/foo')],
                    [],
                    null,
                    new ResourceSet(),
                );

                $pod1 = new Pod('p1', 1, [$c1]);

                $job1 = new CDJob(
                    name: 'job1',
                    pods: [$pod1],
                    completionsCount: 1,
                    isParallel: false,
                    completion: CDJob\CompletionMode::Common,
                    successCondition: null,
                    timeLimit: 10,
                    shelfLife: 20,
                    planning: CDJob\Planning::Scheduled,
                    planningSchedule: '*',
                );

                $callback($job1, ['foo' => ['7.4' => $image1]], ['foo' => $volume1], 'a-prefix');

                return $cd;
            });
    }

    public function testRunWithKubernetes136(): void
    {
        $kubeClient = $this->createMock(KubeClient::class);
        $cd = $this->createMock(CompiledDeploymentInterface::class);
        $this->buildCDForVersionLevel($cd);

        $kubeClient->expects($this->atLeastOnce())->method('setNamespace')->with('default_namespace');
        $repo = $this->createMock(DeploymentRepository::class);
        $kubeClient->method('__call')->willReturnMap([['cronJobs', [], $repo]]);
        $repo->method('setFieldSelector')->willReturnSelf();
        $repo->method('first')->willReturn(null);
        $repo->method('exists')->willReturn(false);

        $capturedSpec = null;
        $repo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (CronJob $model) use (&$capturedSpec): array {
                    $capturedSpec = $model->toArray()['spec']['jobTemplate']['spec']['template']['spec'];
                    return ['foo'];
                }
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success');
        $promise->expects($this->never())->method('fail');

        $transcriber = new CronJobTranscriber('paas.east.teknoo.net', '1.36');
        $transcriber->setSleepService($this->createStub(SleepServiceInterface::class));
        $this->assertInstanceOf(CronJobTranscriber::class, $transcriber->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        ));

        $this->assertIsArray($capturedSpec);
        $this->assertFalse($capturedSpec['hostUsers']);
        $this->assertArrayNotHasKey('initContainers', $capturedSpec);
        $this->assertSame(
            [
                'name' => 'foo1-volume',
                'image' => [
                    'reference' => 'repository.teknoo.run/foo1',
                    'pullPolicy' => 'Always',
                ],
            ],
            $capturedSpec['volumes'][0],
        );
    }

    public function testRunWithKubernetes135Explicit(): void
    {
        $kubeClient = $this->createMock(KubeClient::class);
        $cd = $this->createMock(CompiledDeploymentInterface::class);
        $this->buildCDForVersionLevel($cd);

        $kubeClient->expects($this->atLeastOnce())->method('setNamespace')->with('default_namespace');
        $repo = $this->createMock(DeploymentRepository::class);
        $kubeClient->method('__call')->willReturnMap([['cronJobs', [], $repo]]);
        $repo->method('setFieldSelector')->willReturnSelf();
        $repo->method('first')->willReturn(null);
        $repo->method('exists')->willReturn(false);

        $capturedSpec = null;
        $repo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (CronJob $model) use (&$capturedSpec): array {
                    $capturedSpec = $model->toArray()['spec']['jobTemplate']['spec']['template']['spec'];
                    return ['foo'];
                }
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success');
        $promise->expects($this->never())->method('fail');

        $transcriber = new CronJobTranscriber('paas.east.teknoo.net', '1.35');
        $transcriber->setSleepService($this->createStub(SleepServiceInterface::class));
        $this->assertInstanceOf(CronJobTranscriber::class, $transcriber->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        ));

        $this->assertIsArray($capturedSpec);
        $this->assertArrayNotHasKey('hostUsers', $capturedSpec);
        $this->assertArrayNotHasKey('initContainers', $capturedSpec);
        $this->assertSame(
            [
                'name' => 'foo1-volume',
                'image' => [
                    'reference' => 'repository.teknoo.run/foo1',
                    'pullPolicy' => 'Always',
                ],
            ],
            $capturedSpec['volumes'][0],
        );
    }

    public function testRunWithKubernetes130Explicit(): void
    {
        $kubeClient = $this->createMock(KubeClient::class);
        $cd = $this->createMock(CompiledDeploymentInterface::class);
        $this->buildCDForVersionLevel($cd);

        $kubeClient->expects($this->atLeastOnce())->method('setNamespace')->with('default_namespace');
        $repo = $this->createMock(DeploymentRepository::class);
        $kubeClient->method('__call')->willReturnMap([['cronJobs', [], $repo]]);
        $repo->method('setFieldSelector')->willReturnSelf();
        $repo->method('first')->willReturn(null);
        $repo->method('exists')->willReturn(false);

        $capturedSpec = null;
        $repo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (CronJob $model) use (&$capturedSpec): array {
                    $capturedSpec = $model->toArray()['spec']['jobTemplate']['spec']['template']['spec'];
                    return ['foo'];
                }
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success');
        $promise->expects($this->never())->method('fail');

        $transcriber = new CronJobTranscriber('paas.east.teknoo.net', '1.30');
        $transcriber->setSleepService($this->createStub(SleepServiceInterface::class));
        $this->assertInstanceOf(CronJobTranscriber::class, $transcriber->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        ));

        $this->assertIsArray($capturedSpec);
        $this->assertArrayNotHasKey('hostUsers', $capturedSpec);
        $this->assertArrayHasKey('initContainers', $capturedSpec);
        $this->assertSame('foo1', $capturedSpec['initContainers'][0]['name']);
        $this->assertSame(
            [
                'name' => 'foo1-volume',
                'emptyDir' => [],
            ],
            $capturedSpec['volumes'][0],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function runTranscribeWithClusterVersion(
        string $configuredVersion,
        mixed $clusterVersionPayload,
    ): array {
        $kubeClient = $this->createMock(KubeClient::class);
        $cd = $this->createMock(CompiledDeploymentInterface::class);
        $this->buildCDForVersionLevel($cd);

        $kubeClient->expects($this->atLeastOnce())->method('setNamespace')->with('default_namespace');
        $kubeClient->method('version')->willReturn($clusterVersionPayload);

        $repo = $this->createMock(DeploymentRepository::class);
        $kubeClient->method('__call')->willReturnMap([['cronJobs', [], $repo]]);
        $repo->method('setFieldSelector')->willReturnSelf();
        $repo->method('first')->willReturn(null);
        $repo->method('exists')->willReturn(false);

        $capturedSpec = null;
        $repo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (CronJob $model) use (&$capturedSpec): array {
                    $capturedSpec = $model->toArray()['spec']['jobTemplate']['spec']['template']['spec'];
                    return ['foo'];
                }
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success');
        $promise->expects($this->never())->method('fail');

        $transcriber = new CronJobTranscriber('paas.east.teknoo.net', $configuredVersion);
        $transcriber->setSleepService($this->createStub(SleepServiceInterface::class));
        $this->assertInstanceOf(CronJobTranscriber::class, $transcriber->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        ));

        $this->assertIsArray($capturedSpec);
        return $capturedSpec;
    }

    public function testValidateVersionClampsToLowerCluster(): void
    {
        $capturedSpec = $this->runTranscribeWithClusterVersion('1.36', ['gitVersion' => 'v1.30.5']);

        $this->assertArrayNotHasKey('hostUsers', $capturedSpec);
        $this->assertArrayHasKey('initContainers', $capturedSpec);
    }

    public function testValidateVersionKeepsConfiguredWhenClusterHigher(): void
    {
        $capturedSpec = $this->runTranscribeWithClusterVersion('1.36', ['gitVersion' => 'v1.40.0']);

        $this->assertFalse($capturedSpec['hostUsers']);
        $this->assertArrayNotHasKey('initContainers', $capturedSpec);
    }

    public function testValidateVersionFallbackOnMissingGitVersion(): void
    {
        $capturedSpec = $this->runTranscribeWithClusterVersion('1.36', []);

        $this->assertFalse($capturedSpec['hostUsers']);
        $this->assertArrayNotHasKey('initContainers', $capturedSpec);
    }

    public function testValidateVersionFallbackOnGarbageGitVersion(): void
    {
        $capturedSpec = $this->runTranscribeWithClusterVersion('1.36', ['gitVersion' => 'garbage']);

        $this->assertFalse($capturedSpec['hostUsers']);
        $this->assertArrayNotHasKey('initContainers', $capturedSpec);
    }

    /**
     * @param callable(int): bool $exists Receives the rank of the call to `exists()`, from 1
     * @return array{0: list<string>, 1: array<string, mixed>} ordered calls and options of the deletion
     */
    private function redeploy(callable $exists, PromiseInterface $promise, ?CDJob $job = null): array
    {
        $calls = [];
        $options = [];
        $checks = 0;

        $repo = $this->createStub(CronJobRepository::class);
        $repo->method('setFieldSelector')->willReturnSelf();
        $repo->method('first')->willReturn(new CronJob(['metadata' => ['name' => 'a-prefix-backup-dump-cronjob']]));
        $repo->method('exists')->willReturnCallback(
            static function (string $name) use (&$calls, &$checks, $exists): bool {
                $calls[] = 'exists ' . $name;

                return $exists(++$checks);
            }
        );
        $repo->method('delete')->willReturnCallback(
            static function (CronJob $model, DeleteOptions $deleteOptions) use (&$calls, &$options): array {
                $calls[] = 'delete ' . $model->getMetadata('name');
                $options = $deleteOptions->toArray();

                return [];
            }
        );
        $repo->method('apply')->willReturnCallback(
            static function (CronJob $model) use (&$calls): array {
                $calls[] = 'apply ' . $model->getMetadata('name');

                return ['foo'];
            }
        );

        $kubeClient = $this->createStub(KubeClient::class);
        $kubeClient->method('__call')->willReturnMap([['cronJobs', [], $repo]]);

        $cd = $this->createStub(CompiledDeploymentInterface::class);
        $cd->method('foreachJob')
            ->willReturnCallback(function (callable $callback) use ($cd, $job): Stub {
                $callback($job ?? $this->buildScheduledJob(), [], [], 'a-prefix');

                return $cd;
            });

        $sleepService = $this->createStub(SleepServiceInterface::class);
        $sleepService->method('wait')->willReturnCallback(
            static function (int $seconds) use (&$calls, $sleepService): SleepServiceInterface {
                $calls[] = 'wait ' . $seconds;

                return $sleepService;
            }
        );

        $this->buildTranscriber()->setSleepService($sleepService)->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        );

        return [$calls, $options];
    }

    public function testRunKeepsTheJobsOfThePreviousCronJobAndWaitsForItsDeletion(): void
    {
        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success')->with([['foo']]);
        $promise->expects($this->never())->method('fail');

        //Still there at the first check after the deletion
        [$calls, $options] = $this->redeploy(static fn (int $check): bool => 3 > $check, $promise);

        $this->assertSame(['propagationPolicy' => 'Orphan', 'gracePeriodSeconds' => 0], $options);
        $this->assertSame(
            [
                'exists a-prefix-backup-dump-cronjob',
                'delete a-prefix-backup-dump-cronjob',
                'wait 2',
                'exists a-prefix-backup-dump-cronjob',
                'wait 2',
                'exists a-prefix-backup-dump-cronjob',
                'apply a-prefix-backup-dump-cronjob',
            ],
            $calls,
        );
    }

    public function testRunFailsWhenThePreviousCronJobIsNeverDeleted(): void
    {
        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->never())->method('success');
        $promise->expects($this->once())
            ->method('fail')
            ->with(
                new DeletionTimeoutException(
                    'The previous CronJob a-prefix-backup-dump-cronjob is still not deleted after 30 seconds'
                )
            );

        [$calls] = $this->redeploy(static fn (): bool => true, $promise);

        $this->assertCount(15, array_keys($calls, 'wait 2', true));
        $this->assertNotContains('apply a-prefix-backup-dump-cronjob', $calls);
    }

    public function testRunRefusesAnotherSuccessCodeThan0WithoutDeletingThePreviousCronJob(): void
    {
        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->never())->method('success');
        $promise->expects($this->once())
            ->method('fail')
            ->with(
                new InvalidArgumentException('Kubernetes accepts only the exit code 0 in `success-on`, job backup')
            );

        [$calls] = $this->redeploy(
            static fn (): bool => true,
            $promise,
            new CDJob(
                name: 'backup',
                pods: [new Pod('dump', 1, [new Container('dump', 'registry.hub.docker.com/library/alpine', '3.20')])],
                planning: CDJob\Planning::Scheduled,
                planningSchedule: '17 3 * * *',
                successCondition: new SuccessCondition([0, 5], [1]),
            ),
        );

        $this->assertSame([], $calls);
    }
}
