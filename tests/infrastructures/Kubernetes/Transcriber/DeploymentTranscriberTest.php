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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Container;
use Teknoo\East\Paas\Compilation\CompiledDeployment\HealthCheck;
use Teknoo\East\Paas\Compilation\CompiledDeployment\HealthCheckType;
use Teknoo\East\Paas\Compilation\CompiledDeployment\Image\Image;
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
use Teknoo\East\Paas\Infrastructures\Kubernetes\Transcriber\DeploymentTranscriber;
use Teknoo\Kubernetes\Client as KubeClient;
use Teknoo\Kubernetes\Model\Deployment;
use Teknoo\Kubernetes\Repository\DeploymentRepository;
use Teknoo\Recipe\Promise\PromiseInterface;

use function strlen;

/**
 * @license     http://teknoo.software/license/bsd-3         3-Clause BSD License
 * @author      Richard Déloge <richard@teknoo.software>
 */
#[CoversClass(DeploymentTranscriber::class)]
class DeploymentTranscriberTest extends TestCase
{
    public function buildTranscriber(): DeploymentTranscriber
    {
        return new DeploymentTranscriber();
    }

    public function testRun(): void
    {
        $kubeClient = $this->createMock(KubeClient::class);
        $cd = $this->createMock(CompiledDeploymentInterface::class);

        $cd->expects($this->once())
            ->method('foreachPod')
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

                $callback($pod1, ['foo' => ['7.4' => $image1]], ['foo' => $volume1], 'a-prefix');
                $callback(
                    $pod2,
                    [
                        'bar' => ['7.4' => $image2]
                    ],
                    [
                        'bar' => $volume2,
                        'data' => new PersistentVolume('data', 'bar'),
                        'vault' => new SecretVolume('vault', '/secret', 'bar'),
                        'map' => new MapVolume('bar', '/bar', 'bar'),
                    ],
                    'a-prefix',
                );
                $callback(
                    $pod2,
                    [
                    ],
                    [
                    ],
                    'a-prefix',
                );
                $callback(
                    $pod3,
                    [
                    ],
                    [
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
                ['deployments', [], $dRepo],
            ]);

        $dRepo
            ->method('setLabelSelector')
            ->willReturnSelf();


        $dRepo->expects($this->exactly(3))
            ->method('first')
            ->willReturnOnConsecutiveCalls(
                null,
                new Deployment(['metadata' => ['name' => 'foo']]),
                null,
            );

        $dRepo->expects($this->exactly(3))
            ->method('apply')
            ->willReturn(['foo']);

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->exactly(3))->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        $this->assertInstanceOf(DeploymentTranscriber::class, $this->buildTranscriber()->transcribe(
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
            ->method('foreachPod')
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

                $callback($pod1, ['foo' => ['7.4' => $image1]], ['foo' => $volume1], 'a-prefix');
                $callback(
                    $pod2,
                    [
                        'bar' => ['7.4' => $image2]
                    ],
                    [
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
                ['deployments', [], $dRepo],
            ]);

        $dRepo
            ->method('setLabelSelector')
            ->willReturnSelf();

        $dRepo->expects($this->exactly(2))
            ->method('first')
            ->willReturnOnConsecutiveCalls(
                null,
                new Deployment(['metadata' => ['name' => 'foo']]),
            );

        $dRepo->expects($this->exactly(2))
            ->method('apply')
            ->willReturn(['foo']);

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->exactly(2))->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        $this->assertInstanceOf(DeploymentTranscriber::class, $this->buildTranscriber()->transcribe(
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
            ->method('foreachPod')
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

                $callback($pod1, ['foo' => ['7.4' => $image1]], ['foo' => $volume1], 'a-prefix');
                $callback(
                    $pod2,
                    [
                        'bar' => ['7.4' => $image2]
                    ],
                    [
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
                ['deployments', [], $dRepo],
            ]);

        $dRepo
            ->method('setLabelSelector')
            ->willReturnSelf();

        $dRepo->expects($this->exactly(2))
            ->method('first')
            ->willReturnOnConsecutiveCalls(
                null,
                new Deployment(['metadata' => ['name' => 'foo']]),
            );

        $dRepo->expects($this->exactly(2))
            ->method('apply')
            ->willReturn(['foo']);

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->exactly(2))->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        $this->assertInstanceOf(DeploymentTranscriber::class, $this->buildTranscriber()->transcribe(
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
            ->method('foreachPod')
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

                $callback($pod1, ['foo' => ['7.4' => $image1]], ['foo' => $volume1], 'a-prefix');
                $callback($pod2, ['bar' => ['7.4' => $image2]], ['bar' => $volume2], 'a-prefix');
                return $cd;
            });

        $repo = $this->createMock(DeploymentRepository::class);
        $kubeClient
            ->expects($this->atLeastOnce())
            ->method('__call')
            ->with('deployments')
            ->willReturn($repo);

        $repo
            ->method('setLabelSelector')
            ->willReturnSelf();

        $call = 0;
        $repo->expects($this->exactly(2))
            ->method('first')
            ->willReturnCallback(
                function () use (&$call): null {
                    if (0 < $call++) {
                        throw new DomainException('foo');
                    }

                    return null;
                },
            );

        $repo->expects($this->once())
            ->method('apply')
            ->willReturn(['foo']);

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success')->with(['foo']);
        $promise->expects($this->once())->method('fail');

        $this->assertInstanceOf(DeploymentTranscriber::class, $this->buildTranscriber()->transcribe(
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
            ->method('foreachPod')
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

                $callback($pod1, ['foo' => ['7.4' => $image1]], ['foo' => $volume1], 'a-prefix');
                $callback($pod2, ['bar' => ['7.4' => $image2]], ['bar' => $volume2], 'a-prefix');
                return $cd;
            });

        $repo = $this->createMock(DeploymentRepository::class);
        $kubeClient
            ->expects($this->atLeastOnce())
            ->method('__call')
            ->with('deployments')
            ->willReturn($repo);

        $repo
            ->method('setLabelSelector')
            ->willReturnSelf();

        $repo->expects($this->exactly(2))
            ->method('first')
            ->willReturnOnConsecutiveCalls(
                null,
                new Deployment(['metadata' => ['name' => 'foo']]),
            );

        $call = 0;
        $repo->expects($this->exactly(2))
            ->method('apply')
            ->willReturnCallback(
                function () use (&$call): array {
                    if (0 < $call++) {
                        throw new DomainException('foo');
                    }

                    return ['foo'];
                },
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success')->with(['foo']);
        $promise->expects($this->once())->method('fail');

        $this->assertInstanceOf(DeploymentTranscriber::class, $this->buildTranscriber()->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        ));
    }

    private function buildCDForVersionLevel(CompiledDeploymentInterface $cd): void
    {
        $cd->expects($this->once())
            ->method('foreachPod')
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

                $callback($pod1, ['foo' => ['7.4' => $image1]], ['foo' => $volume1], 'a-prefix');

                return $cd;
            });
    }

    public function testRunWithKubernetes136(): void
    {
        $kubeClient = $this->createMock(KubeClient::class);
        $cd = $this->createMock(CompiledDeploymentInterface::class);
        $this->buildCDForVersionLevel($cd);

        $kubeClient->expects($this->atLeastOnce())->method('setNamespace')->with('default_namespace');
        $dRepo = $this->createMock(DeploymentRepository::class);
        $kubeClient->method('__call')->willReturnMap([['deployments', [], $dRepo]]);
        $dRepo->method('setLabelSelector')->willReturnSelf();
        $dRepo->method('first')->willReturn(null);

        $capturedSpec = null;
        $dRepo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (Deployment $model) use (&$capturedSpec): array {
                    $capturedSpec = $model->toArray()['spec']['template']['spec'];
                    return ['foo'];
                }
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        $transcriber = new DeploymentTranscriber('paas.east.teknoo.net', '1.36');
        $this->assertInstanceOf(DeploymentTranscriber::class, $transcriber->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        ));

        $this->assertIsArray($capturedSpec);
        $this->assertArrayHasKey('hostUsers', $capturedSpec);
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
        $dRepo = $this->createMock(DeploymentRepository::class);
        $kubeClient->method('__call')->willReturnMap([['deployments', [], $dRepo]]);
        $dRepo->method('setLabelSelector')->willReturnSelf();
        $dRepo->method('first')->willReturn(null);

        $capturedSpec = null;
        $dRepo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (Deployment $model) use (&$capturedSpec): array {
                    $capturedSpec = $model->toArray()['spec']['template']['spec'];
                    return ['foo'];
                }
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        $transcriber = new DeploymentTranscriber('paas.east.teknoo.net', '1.35');
        $this->assertInstanceOf(DeploymentTranscriber::class, $transcriber->transcribe(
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
        $dRepo = $this->createMock(DeploymentRepository::class);
        $kubeClient->method('__call')->willReturnMap([['deployments', [], $dRepo]]);
        $dRepo->method('setLabelSelector')->willReturnSelf();
        $dRepo->method('first')->willReturn(null);

        $capturedSpec = null;
        $dRepo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (Deployment $model) use (&$capturedSpec): array {
                    $capturedSpec = $model->toArray()['spec']['template']['spec'];
                    return ['foo'];
                }
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        $transcriber = new DeploymentTranscriber('paas.east.teknoo.net', '1.30');
        $this->assertInstanceOf(DeploymentTranscriber::class, $transcriber->transcribe(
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
        $this->assertSame('repository.teknoo.run/foo1', $capturedSpec['initContainers'][0]['image']);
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

        $dRepo = $this->createMock(DeploymentRepository::class);
        $kubeClient->method('__call')->willReturnMap([['deployments', [], $dRepo]]);
        $dRepo->method('setLabelSelector')->willReturnSelf();
        $dRepo->method('first')->willReturn(null);

        $capturedSpec = null;
        $dRepo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (Deployment $model) use (&$capturedSpec): array {
                    $capturedSpec = $model->toArray()['spec']['template']['spec'];
                    return ['foo'];
                }
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        $transcriber = new DeploymentTranscriber('paas.east.teknoo.net', $configuredVersion);
        $this->assertInstanceOf(DeploymentTranscriber::class, $transcriber->transcribe(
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
     * @return array{0: list<array<string, string>>, 1: array<string, mixed>} label selectors used to find the
     *     previous Deployment and the applied Deployment
     */
    private function runWithPodName(string $podName, string $prefix): array
    {
        $kubeClient = $this->createMock(KubeClient::class);
        $cd = $this->createMock(CompiledDeploymentInterface::class);

        $cd->expects($this->once())
            ->method('foreachPod')
            ->willReturnCallback(function (callable $callback) use ($cd, $podName, $prefix): MockObject {
                $callback(
                    new Pod($podName, 1, [new Container('php', 'registry.hub.docker.com/library/php', '8.4')]),
                    [],
                    [],
                    $prefix,
                );

                return $cd;
            });

        $selectors = [];
        $manifest = [];
        $dRepo = $this->createMock(DeploymentRepository::class);
        $kubeClient->expects($this->atLeastOnce())->method('setNamespace')->with('default_namespace');
        $kubeClient->method('__call')->willReturnMap([['deployments', [], $dRepo]]);
        $dRepo->expects($this->once())
            ->method('setLabelSelector')
            ->willReturnCallback(
                function (array $selector) use (&$selectors, $dRepo): DeploymentRepository {
                    $selectors[] = $selector;
                    return $dRepo;
                }
            );
        $dRepo->method('first')->willReturn(null);
        $dRepo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (Deployment $model) use (&$manifest): array {
                    $manifest = $model->toArray();
                    return ['foo'];
                }
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        $this->buildTranscriber()->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        );

        return [$selectors, $manifest];
    }

    public function testRunWithShortNameKeepsTheLabelsAndTheSelectors(): void
    {
        [$selectors, $manifest] = $this->runWithPodName('php-pods', 'a-prefix');

        $this->assertSame([['name' => 'a-prefix-php-pods']], $selectors);
        $this->assertSame('a-prefix-php-pods-dplmt', $manifest['metadata']['name']);
        $this->assertSame(['name' => 'a-prefix-php-pods'], $manifest['metadata']['labels']);
        $this->assertSame(['name' => 'a-prefix-php-pods'], $manifest['spec']['selector']['matchLabels']);
        $this->assertSame(
            ['name' => 'a-prefix-php-pods', 'vname' => 'a-prefix-php-pods-v1'],
            $manifest['spec']['template']['metadata']['labels'],
        );
    }

    public function testRunWithLongPrefixBoundsTheLabelsAndTheSelectors(): void
    {
        //65 characters, Kubernetes limits the value of a label to 63 characters. The label, its selectors and the
        //selector of the Service in front of these pods must stay equal
        [$selectors, $manifest] = $this->runWithPodName(
            'php-pods-frontend',
            'a-customer-project-deployed-on-a-shared-cluster',
        );

        $bounded = 'a-customer-project-deployed-on-a-shared-cluster-php-pods-2e3a9';
        $this->assertLessThanOrEqual(63, strlen($bounded));

        $this->assertSame([['name' => $bounded]], $selectors);
        $this->assertSame(
            'a-customer-project-deployed-on-a-shared-cluster-php-pods-frontend-dplmt',
            $manifest['metadata']['name'],
        );
        $this->assertSame(['name' => $bounded], $manifest['metadata']['labels']);
        $this->assertSame(['name' => $bounded], $manifest['spec']['selector']['matchLabels']);
        $this->assertSame(
            [
                'name' => $bounded,
                'vname' => 'a-customer-project-deployed-on-a-shared-cluster-php-pods-d209c',
            ],
            $manifest['spec']['template']['metadata']['labels'],
        );
    }

    /**
     * @return array<string, array{0: UpgradeStrategy, 1: bool, 2: array<string, mixed>}>
     */
    public static function upgradeStrategiesProvider(): array
    {
        $rolling = ['type' => 'RollingUpdate', 'rollingUpdate' => ['maxSurge' => 2, 'maxUnavailable' => 1]];

        return [
            'rolling upgrade' => [UpgradeStrategy::RollingUpgrade, false, $rolling],
            'recreate' => [UpgradeStrategy::Recreate, false, ['type' => 'Recreate']],
            'update, rolling upgrade' => [UpgradeStrategy::RollingUpgrade, true, $rolling],
            'update, recreate' => [
                UpgradeStrategy::Recreate,
                true,
                ['type' => 'Recreate', 'rollingUpdate' => null],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $expectedStrategy
     */
    #[DataProvider('upgradeStrategiesProvider')]
    public function testRunErasesTheRollingUpdateOfThePreviousDeployment(
        UpgradeStrategy $upgradeStrategy,
        bool $isUpdate,
        array $expectedStrategy,
    ): void {
        $cd = $this->createStub(CompiledDeploymentInterface::class);
        $cd->method('foreachPod')
            ->willReturnCallback(
                function (callable $callback) use ($cd, $upgradeStrategy): Stub {
                    $callback(
                        new Pod(
                            name: 'demo',
                            replicas: 2,
                            containers: [new Container('nginx', 'registry.hub.docker.com/library/nginx', 'alpine')],
                            maxUpgradingPods: 2,
                            maxUnavailablePods: 1,
                            upgradeStrategy: $upgradeStrategy,
                        ),
                        [],
                        [],
                        'a-prefix',
                    );

                    return $cd;
                }
            );

        $previous = null;
        if ($isUpdate) {
            $previous = new Deployment(['metadata' => ['name' => 'a-prefix-demo-dplmt']]);
        }

        $manifest = [];
        $dRepo = $this->createMock(DeploymentRepository::class);
        $dRepo->method('setLabelSelector')->willReturnSelf();
        $dRepo->method('first')->willReturn($previous);
        $dRepo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (Deployment $model) use (&$manifest): array {
                    $manifest = $model->toArray();

                    return ['foo'];
                }
            );

        $kubeClient = $this->createStub(KubeClient::class);
        $kubeClient->method('__call')->willReturnMap([['deployments', [], $dRepo]]);

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        $this->buildTranscriber()->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        );

        $this->assertSame($expectedStrategy, $manifest['spec']['strategy']);
    }
}
