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
use Teknoo\East\Paas\Contracts\Compilation\CompiledDeployment\VolumeInterface;
use Teknoo\East\Paas\Contracts\Compilation\CompiledDeploymentInterface;
use Teknoo\East\Paas\Infrastructures\Kubernetes\Exception\InvalidArgumentException;
use Teknoo\East\Paas\Infrastructures\Kubernetes\Transcriber\StatefulSetsTranscriber;
use Teknoo\Kubernetes\Client as KubeClient;
use Teknoo\Kubernetes\Collection\PodCollection;
use Teknoo\Kubernetes\Model\Deployment;
use Teknoo\Kubernetes\Model\Pod as PodModel;
use Teknoo\Kubernetes\Model\StatefulSet;
use Teknoo\Kubernetes\Repository\PodRepository;
use Teknoo\Kubernetes\Repository\StatefulSetRepository;
use Teknoo\Recipe\Promise\PromiseInterface;

use function strlen;

/**
 * @license     http://teknoo.software/license/bsd-3         3-Clause BSD License
 * @author      Richard Déloge <richard@teknoo.software>
 */
#[CoversClass(StatefulSetsTranscriber::class)]
class StatefulSetsTranscriberTest extends TestCase
{
    public function buildTranscriber(): StatefulSetsTranscriber
    {
        return new StatefulSetsTranscriber();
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
                    new ResourceSet(),
                );
                $c3 = new Container(
                    'c3',
                    'alpine',
                    '3.16',
                    [8080],
                    [],
                    ['foo' => 'bar', 'bar' => 'foo'],
                    null,
                    new ResourceSet([
                        new Resource('cpu', '100m', '200m'),
                        new Resource('cpu', '100m', '200m'),
                    ]),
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

                $pod1 = new Pod('p1', 1, [$c1], isStateless: false);
                $pod2 = new Pod(
                    'p2',
                    1,
                    [$c2, $c3, $c4],
                    upgradeStrategy: UpgradeStrategy::Recreate,
                    fsGroup: 1000,
                    requires: ['x86_64', 'avx'],
                    isStateless: false,
                );
                $pod3 = new Pod(
                    'p3',
                    1,
                    [$c2, $c3, $c4],
                    upgradeStrategy: UpgradeStrategy::Recreate,
                    fsGroup: 1000,
                    requires: ['x86_64', 'avx'],
                    isStateless: true,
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

        $sfsRepo = $this->createMock(StatefulSetRepository::class);
        $pRepo = $this->createStub(PodRepository::class);

        $kubeClient->expects($this->atLeastOnce())
            ->method('setNamespace')
            ->with('default_namespace');

        $kubeClient
            ->method('__call')
            ->willReturnMap([
                ['statefulsets', [], $sfsRepo],
                ['pods', [], $pRepo],
            ]);

        $sfsRepo
            ->method('setLabelSelector')
            ->willReturnSelf();

        $pRepo
            ->method('setLabelSelector')
            ->willReturnSelf();

        $sfsRepo->expects($this->exactly(3))
            ->method('first')
            ->willReturnOnConsecutiveCalls(
                null,
                new Deployment(['metadata' => ['name' => 'foo']]),
                null,
            );

        $pRepo
            ->method('find')
            ->willReturnOnConsecutiveCalls(
                new PodCollection([new PodModel(['metadata' => ['name' => 'foo']])]),
                null,
            );

        $sfsRepo->expects($this->exactly(3))
            ->method('apply')
            ->willReturn(['foo']);

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->exactly(3))->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        $this->assertInstanceOf(StatefulSetsTranscriber::class, $this->buildTranscriber()->transcribe(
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

                $pod1 = new Pod(
                    name: 'p1',
                    replicas: 1,
                    containers: [$c1],
                    ociRegistryConfigName: 'foo',
                    isStateless: false,
                    upgradeStrategy: UpgradeStrategy::Recreate
                );
                $pod2 = new Pod(
                    name: 'p2',
                    replicas: 1,
                    containers: [$c2, $c3],
                    fsGroup: 1000,
                    requires: ['x86_64', 'avx'],
                    isStateless: false,
                    upgradeStrategy: UpgradeStrategy::Recreate,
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
                    ],
                    'a-prefix',
                );
                return $cd;
            });

        $sfsRepo = $this->createMock(StatefulSetRepository::class);
        $pRepo = $this->createMock(PodRepository::class);

        $kubeClient->expects($this->atLeastOnce())
            ->method('setNamespace')
            ->with('default_namespace');

        $kubeClient
            ->method('__call')
            ->willReturnMap([
                ['statefulsets', [], $sfsRepo],
                ['pods', [], $pRepo],
            ]);

        $sfsRepo
            ->method('setLabelSelector')
            ->willReturnSelf();

        $pRepo
            ->method('setLabelSelector')
            ->willReturnSelf();

        $sfsRepo->expects($this->exactly(2))
            ->method('first')
            ->willReturnOnConsecutiveCalls(
                null,
                new Deployment(['metadata' => ['name' => 'foo']]),
            );

        $pRepo
            ->method('find')
            ->willReturnOnConsecutiveCalls(
                new PodCollection([
                    new PodModel(['metadata' => ['name' => 'foo']]),
                    new PodModel(['metadata' => ['name' => 'foo']]),
                ]),
                new PodCollection([]),
            );

        $sfsRepo->expects($this->exactly(2))
            ->method('apply')
            ->willReturn(['foo']);

        $pRepo->expects($this->exactly(2))
            ->method('delete')
            ->willReturn(['foo']);

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->exactly(2))->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        $this->assertInstanceOf(StatefulSetsTranscriber::class, $this->buildTranscriber()->transcribe(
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

                $pod1 = new Pod(
                    name: 'p1',
                    replicas: 1,
                    containers: [$c1],
                    ociRegistryConfigName: new Reference('oci-registry-config-name'),
                    isStateless: false,
                    upgradeStrategy: UpgradeStrategy::Recreate
                );
                $pod2 = new Pod(
                    name: 'p2',
                    replicas: 1,
                    containers: [$c2, $c3],
                    fsGroup: 1000,
                    requires: ['x86_64', 'avx'],
                    isStateless: false,
                    upgradeStrategy: UpgradeStrategy::Recreate,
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
                    ],
                    'a-prefix',
                );
                return $cd;
            });

        $sfsRepo = $this->createMock(StatefulSetRepository::class);
        $pRepo = $this->createMock(PodRepository::class);

        $kubeClient->expects($this->atLeastOnce())
            ->method('setNamespace')
            ->with('default_namespace');

        $kubeClient
            ->method('__call')
            ->willReturnMap([
                ['statefulsets', [], $sfsRepo],
                ['pods', [], $pRepo],
            ]);

        $sfsRepo
            ->method('setLabelSelector')
            ->willReturnSelf();

        $pRepo
            ->method('setLabelSelector')
            ->willReturnSelf();

        $sfsRepo->expects($this->exactly(2))
            ->method('first')
            ->willReturnOnConsecutiveCalls(
                null,
                new Deployment(['metadata' => ['name' => 'foo']]),
            );

        $pRepo
            ->method('find')
            ->willReturnOnConsecutiveCalls(
                new PodCollection([
                    new PodModel(['metadata' => ['name' => 'foo']]),
                    new PodModel(['metadata' => ['name' => 'foo']]),
                ]),
                new PodCollection([]),
            );

        $sfsRepo->expects($this->exactly(2))
            ->method('apply')
            ->willReturn(['foo']);

        $pRepo->expects($this->exactly(2))
            ->method('delete')
            ->willReturn(['foo']);

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->exactly(2))->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        $this->assertInstanceOf(StatefulSetsTranscriber::class, $this->buildTranscriber()->transcribe(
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

                $pod1 = new Pod('p1', 1, [$c1], isStateless: false);
                $pod2 = new Pod('p2', 1, [$c2, $c3], upgradeStrategy: UpgradeStrategy::RollingUpgrade, fsGroup: 1000, isStateless: false);

                $callback($pod1, ['foo' => ['7.4' => $image1]], ['foo' => $volume1], 'a-prefix');
                $callback($pod2, ['bar' => ['7.4' => $image2]], ['bar' => $volume2], 'a-prefix');
                return $cd;
            });

        $repo = $this->createMock(StatefulSetRepository::class);
        $kubeClient
            ->expects($this->atLeastOnce())
            ->method('__call')
            ->with('statefulsets')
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

        $this->assertInstanceOf(StatefulSetsTranscriber::class, $this->buildTranscriber()->transcribe(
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

                $pod1 = new Pod('p1', 1, [$c1], isStateless: false);
                $pod2 = new Pod('p2', 1, [$c2], fsGroup: 1000, requires: ['x86_64', 'avx'], isStateless: false);

                $callback($pod1, ['foo' => ['7.4' => $image1]], ['foo' => $volume1], 'a-prefix');
                $callback($pod2, ['bar' => ['7.4' => $image2]], ['bar' => $volume2], 'a-prefix');
                return $cd;
            });

        $repo = $this->createMock(StatefulSetRepository::class);
        $kubeClient
            ->expects($this->atLeastOnce())
            ->method('__call')
            ->with('statefulsets')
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

        $this->assertInstanceOf(StatefulSetsTranscriber::class, $this->buildTranscriber()->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        ));
    }

    /**
     * @param array<string, mixed> $c1Volumes
     * @param array<string, mixed> $c2Volumes
     * @param array<string, mixed> $volumes
     */
    private function buildCDWithVolumesSharedBetweenContainers(
        CompiledDeploymentInterface $cd,
        array $c1Volumes,
        array $c2Volumes,
        array $volumes,
    ): void {
        $cd->expects($this->once())
            ->method('foreachPod')
            ->willReturnCallback(
                function (callable $callback) use ($cd, $c1Volumes, $c2Volumes, $volumes): MockObject {
                    $c1 = new Container(
                        'mariadb',
                        'registry.hub.docker.com/library/mariadb',
                        '11',
                        [3306],
                        $c1Volumes,
                        [],
                        null,
                        new ResourceSet(),
                    );

                    $c2 = new Container(
                        'exporter',
                        'registry.hub.docker.com/library/exporter',
                        '1',
                        [9104],
                        $c2Volumes,
                        [],
                        null,
                        new ResourceSet(),
                    );

                    $pod = new Pod('database', 1, [$c1, $c2], isStateless: false);

                    $callback($pod, [], $volumes, 'a-prefix');

                    return $cd;
                }
            );
    }

    /**
     * @return array<string, mixed>
     */
    private function transcribeAndCapturePodSpec(CompiledDeploymentInterface $cd, string $versionLevel): array
    {
        $kubeClient = $this->createMock(KubeClient::class);
        $kubeClient->expects($this->atLeastOnce())->method('setNamespace')->with('default_namespace');
        $repo = $this->createMock(StatefulSetRepository::class);
        $kubeClient->method('__call')->willReturnMap([['statefulsets', [], $repo]]);
        $repo->method('setLabelSelector')->willReturnSelf();
        $repo->method('first')->willReturn(null);

        $capturedSpec = null;
        $repo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (StatefulSet $model) use (&$capturedSpec): array {
                    $capturedSpec = $model->toArray()['spec']['template']['spec'];
                    return ['foo'];
                }
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        $transcriber = new StatefulSetsTranscriber('paas.east.teknoo.net', $versionLevel);
        $this->assertInstanceOf(StatefulSetsTranscriber::class, $transcriber->transcribe(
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

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: list<string>}>
     */
    public static function versionsForSharedVolumesProvider(): array
    {
        return [
            'embedded volume populated by an init container' => [
                '1.30',
                [
                    'name' => 'foo1-volume',
                    'emptyDir' => [],
                ],
                ['foo1'],
            ],
            'embedded volume mounted from its image' => [
                '1.36',
                [
                    'name' => 'foo1-volume',
                    'image' => [
                        'reference' => 'repository.teknoo.run/foo1',
                        'pullPolicy' => 'Always',
                    ],
                ],
                [],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $expectedEmbeddedVolume
     * @param list<string> $expectedInitContainers
     */
    #[DataProvider('versionsForSharedVolumesProvider')]
    public function testRunWithVolumesSharedBetweenContainers(
        string $versionLevel,
        array $expectedEmbeddedVolume,
        array $expectedInitContainers,
    ): void {
        $cd = $this->createMock(CompiledDeploymentInterface::class);

        $volume = new Volume('foo1', ['foo' => 'bar'], '/foo', '/mount');
        $volume = $volume->withRegistry('repository.teknoo.run');
        $data = new PersistentVolume('data', '/var/lib/mysql', 'demo-data');
        $tls = new SecretVolume('tls', '/etc/tls', 'demo-certs');

        $this->buildCDWithVolumesSharedBetweenContainers(
            cd: $cd,
            c1Volumes: ['foo' => $volume->import('/foo'), 'data' => $data, 'tls' => $tls],
            c2Volumes: ['foo' => $volume->import('/bar'), 'data' => $data, 'tls' => $tls],
            volumes: [
                'mariadb_foo' => $volume,
                'mariadb_data' => $data,
                'mariadb_tls' => $tls,
                'exporter_foo' => $volume,
                'exporter_data' => $data,
                'exporter_tls' => $tls,
            ],
        );

        $capturedSpec = $this->transcribeAndCapturePodSpec($cd, $versionLevel);

        $this->assertSame(
            [
                $expectedEmbeddedVolume,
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
        $this->assertSame(
            $expectedInitContainers,
            array_column($capturedSpec['initContainers'] ?? [], 'name'),
        );
        $this->assertCount(3, $capturedSpec['containers'][0]['volumeMounts']);
        $this->assertCount(3, $capturedSpec['containers'][1]['volumeMounts']);
    }

    public function testRunWithEmbeddedVolumeSharedOnDifferentMountPaths(): void
    {
        $cd = $this->createMock(CompiledDeploymentInterface::class);

        $volume = new Volume('foo1', ['foo' => 'bar'], '/foo', '/mount');
        $volume = $volume->withRegistry('repository.teknoo.run');
        $elsewhere = new Volume('foo1', ['foo' => 'bar'], '/foo', '/elsewhere');
        $elsewhere = $elsewhere->withRegistry('repository.teknoo.run');

        $this->buildCDWithVolumesSharedBetweenContainers(
            cd: $cd,
            c1Volumes: ['foo' => $volume->import('/mount')],
            c2Volumes: ['foo' => $elsewhere->import('/elsewhere')],
            volumes: [
                'mariadb_foo' => $volume,
                'exporter_foo' => $elsewhere,
            ],
        );

        $capturedSpec = $this->transcribeAndCapturePodSpec($cd, '1.30');

        $this->assertSame(
            [
                [
                    'name' => 'foo1-volume',
                    'emptyDir' => [],
                ],
            ],
            $capturedSpec['volumes'],
        );
        $this->assertSame(['foo1'], array_column($capturedSpec['initContainers'], 'name'));
    }

    /**
     * @return array<string, array{0: VolumeInterface, 1: VolumeInterface}>
     */
    public static function conflictingVolumesProvider(): array
    {
        return [
            'two different secrets' => [
                new SecretVolume('tls', '/etc/tls', 'tls-a'),
                new SecretVolume('tls', '/etc/tls', 'tls-b'),
            ],
            'a secret and a map' => [
                new SecretVolume('tls', '/etc/tls', 'tls-a'),
                new MapVolume('tls', '/etc/tls', 'tls-a'),
            ],
            'a persistent volume and a secret' => [
                new PersistentVolume('tls', '/etc/tls', 'tls-a'),
                new SecretVolume('tls', '/etc/tls', 'tls-a'),
            ],
        ];
    }

    #[DataProvider('conflictingVolumesProvider')]
    public function testRunWithConflictingVolumesBetweenContainers(
        VolumeInterface $tlsA,
        VolumeInterface $tlsB,
    ): void {
        $kubeClient = $this->createStub(KubeClient::class);
        $cd = $this->createMock(CompiledDeploymentInterface::class);

        $this->buildCDWithVolumesSharedBetweenContainers(
            cd: $cd,
            c1Volumes: ['tls' => $tlsA],
            c2Volumes: ['tls' => $tlsB],
            volumes: [
                'mariadb_tls' => $tlsA,
                'exporter_tls' => $tlsB,
            ],
        );

        $repo = $this->createMock(StatefulSetRepository::class);
        $kubeClient->method('__call')->willReturnMap([['statefulsets', [], $repo]]);
        $repo->method('setLabelSelector')->willReturnSelf();
        $repo->method('first')->willReturn(null);
        $repo->expects($this->never())->method('apply');

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->never())->method('success');

        $this->expectException(InvalidArgumentException::class);

        new StatefulSetsTranscriber('paas.east.teknoo.net', '1.30')->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        );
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

                $pod1 = new Pod('p1', 1, [$c1], isStateless: false);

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
        $repo = $this->createMock(StatefulSetRepository::class);
        $kubeClient->method('__call')->willReturnMap([['statefulsets', [], $repo]]);
        $repo->method('setLabelSelector')->willReturnSelf();
        $repo->method('first')->willReturn(null);

        $capturedSpec = null;
        $repo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (StatefulSet $model) use (&$capturedSpec): array {
                    $capturedSpec = $model->toArray()['spec']['template']['spec'];
                    return ['foo'];
                }
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        $transcriber = new StatefulSetsTranscriber('paas.east.teknoo.net', '1.36');
        $this->assertInstanceOf(StatefulSetsTranscriber::class, $transcriber->transcribe(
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
        $repo = $this->createMock(StatefulSetRepository::class);
        $kubeClient->method('__call')->willReturnMap([['statefulsets', [], $repo]]);
        $repo->method('setLabelSelector')->willReturnSelf();
        $repo->method('first')->willReturn(null);

        $capturedSpec = null;
        $repo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (StatefulSet $model) use (&$capturedSpec): array {
                    $capturedSpec = $model->toArray()['spec']['template']['spec'];
                    return ['foo'];
                }
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        $transcriber = new StatefulSetsTranscriber('paas.east.teknoo.net', '1.35');
        $this->assertInstanceOf(StatefulSetsTranscriber::class, $transcriber->transcribe(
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
        $repo = $this->createMock(StatefulSetRepository::class);
        $kubeClient->method('__call')->willReturnMap([['statefulsets', [], $repo]]);
        $repo->method('setLabelSelector')->willReturnSelf();
        $repo->method('first')->willReturn(null);

        $capturedSpec = null;
        $repo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (StatefulSet $model) use (&$capturedSpec): array {
                    $capturedSpec = $model->toArray()['spec']['template']['spec'];
                    return ['foo'];
                }
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        $transcriber = new StatefulSetsTranscriber('paas.east.teknoo.net', '1.30');
        $this->assertInstanceOf(StatefulSetsTranscriber::class, $transcriber->transcribe(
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

        $repo = $this->createMock(StatefulSetRepository::class);
        $kubeClient->method('__call')->willReturnMap([['statefulsets', [], $repo]]);
        $repo->method('setLabelSelector')->willReturnSelf();
        $repo->method('first')->willReturn(null);

        $capturedSpec = null;
        $repo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (StatefulSet $model) use (&$capturedSpec): array {
                    $capturedSpec = $model->toArray()['spec']['template']['spec'];
                    return ['foo'];
                }
            );

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        $transcriber = new StatefulSetsTranscriber('paas.east.teknoo.net', $configuredVersion);
        $this->assertInstanceOf(StatefulSetsTranscriber::class, $transcriber->transcribe(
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
     * The previous StatefulSet is in version 2, with the `Recreate` strategy, its pods are deleted with a selector on
     * their label `vname`.
     *
     * @return array{0: list<array<string, string>>, 1: list<array<string, string>>, 2: array<string, mixed>} label
     *     selectors used to find the previous StatefulSet, label selectors used to find its pods, and the applied
     *     StatefulSet
     */
    private function runWithPodName(string $podName, string $prefix): array
    {
        $kubeClient = $this->createMock(KubeClient::class);
        $cd = $this->createMock(CompiledDeploymentInterface::class);

        $cd->expects($this->once())
            ->method('foreachPod')
            ->willReturnCallback(function (callable $callback) use ($cd, $podName, $prefix): MockObject {
                $callback(
                    new Pod(
                        name: $podName,
                        replicas: 1,
                        containers: [new Container('mariadb', 'registry.hub.docker.com/library/mariadb', '11')],
                        upgradeStrategy: UpgradeStrategy::Recreate,
                        isStateless: false,
                    ),
                    [],
                    [],
                    $prefix,
                );

                return $cd;
            });

        $sfsSelectors = [];
        $podsSelectors = [];
        $manifest = [];
        $sfsRepo = $this->createMock(StatefulSetRepository::class);
        $pRepo = $this->createMock(PodRepository::class);
        $kubeClient->expects($this->atLeastOnce())->method('setNamespace')->with('default_namespace');
        $kubeClient->method('__call')->willReturnMap([
            ['statefulsets', [], $sfsRepo],
            ['pods', [], $pRepo],
        ]);

        $sfsRepo->expects($this->once())
            ->method('setLabelSelector')
            ->willReturnCallback(
                function (array $selector) use (&$sfsSelectors, $sfsRepo): StatefulSetRepository {
                    $sfsSelectors[] = $selector;
                    return $sfsRepo;
                }
            );
        $sfsRepo->method('first')->willReturn(
            new StatefulSet(['metadata' => ['name' => 'foo', 'annotations' => ['teknoo.east.paas.version' => 'v2']]]),
        );
        $sfsRepo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (StatefulSet $model) use (&$manifest): array {
                    $manifest = $model->toArray();
                    return ['foo'];
                }
            );

        $pRepo->expects($this->once())
            ->method('setLabelSelector')
            ->willReturnCallback(
                function (array $selector) use (&$podsSelectors, $pRepo): PodRepository {
                    $podsSelectors[] = $selector;
                    return $pRepo;
                }
            );
        $pRepo->method('find')->willReturn(new PodCollection([new PodModel(['metadata' => ['name' => 'foo']])]));
        $pRepo->expects($this->once())->method('delete');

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

        return [$sfsSelectors, $podsSelectors, $manifest];
    }

    public function testRunWithShortNameKeepsTheLabelsAndTheSelectors(): void
    {
        [$sfsSelectors, $podsSelectors, $manifest] = $this->runWithPodName('mariadb-pods', 'a-prefix');

        $this->assertSame([['name' => 'a-prefix-mariadb-pods']], $sfsSelectors);
        $this->assertSame([['vname' => 'a-prefix-mariadb-pods-v2']], $podsSelectors);
        $this->assertSame('a-prefix-mariadb-pods-sfset', $manifest['metadata']['name']);
        $this->assertSame('a-prefix-mariadb-pods', $manifest['spec']['serviceName']);
        $this->assertSame(['name' => 'a-prefix-mariadb-pods'], $manifest['metadata']['labels']);
        $this->assertSame(['name' => 'a-prefix-mariadb-pods'], $manifest['spec']['selector']['matchLabels']);
        $this->assertSame(
            ['name' => 'a-prefix-mariadb-pods', 'vname' => 'a-prefix-mariadb-pods-v3'],
            $manifest['spec']['template']['metadata']['labels'],
        );
    }

    public function testRunWithNameOf52CharactersKeepsTheName(): void
    {
        //46 characters before the `-sfset` suffix, the 52 characters accepted by Kubernetes
        [$sfsSelectors, $podsSelectors, $manifest] = $this->runWithPodName(
            'mariadb-primary-database-for-the-shop',
            'a-prefix',
        );

        $name = 'a-prefix-mariadb-primary-database-for-the-shop';
        $this->assertSame(52, strlen($name . '-sfset'));
        $this->assertSame($name . '-sfset', $manifest['metadata']['name']);
        $this->assertSame($name, $manifest['spec']['serviceName']);
        $this->assertSame([['name' => $name]], $sfsSelectors);
        $this->assertSame([['vname' => $name . '-v2']], $podsSelectors);
        $this->assertSame(['name' => $name], $manifest['spec']['selector']['matchLabels']);
        $this->assertSame(
            ['name' => $name, 'vname' => $name . '-v3'],
            $manifest['spec']['template']['metadata']['labels'],
        );
    }

    public function testRunWithNameOf53CharactersBoundsOnlyTheNameOfTheStatefulSet(): void
    {
        //47 characters before the `-sfset` suffix. The StatefulSet controller writes on its pods the label
        //`controller-revision-hash`, its name followed by a dash and a hash of up to 10 characters, limited to 63
        //characters
        [$sfsSelectors, $podsSelectors, $manifest] = $this->runWithPodName(
            'mariadb-primary-database-for-the-shops',
            'a-prefix',
        );

        $this->assertSame('a-prefix-mariadb-primary-database-for-th-258d9-sfset', $manifest['metadata']['name']);
        $this->assertSame(52, strlen($manifest['metadata']['name']));

        //The labels fit in 63 characters: the previous StatefulSet and its pods are still found with them, the
        //selector still matches the pods and the StatefulSet is still governed by the Service of the pod
        $name = 'a-prefix-mariadb-primary-database-for-the-shops';
        $this->assertSame($name, $manifest['spec']['serviceName']);
        $this->assertSame([['name' => $name]], $sfsSelectors);
        $this->assertSame([['vname' => $name . '-v2']], $podsSelectors);
        $this->assertSame(['name' => $name], $manifest['metadata']['labels']);
        $this->assertSame(['name' => $name], $manifest['spec']['selector']['matchLabels']);
        $this->assertSame(
            ['name' => $name, 'vname' => $name . '-v3'],
            $manifest['spec']['template']['metadata']['labels'],
        );

        //Stable between deployments
        [, , $manifest] = $this->runWithPodName('mariadb-primary-database-for-the-shops', 'a-prefix');
        $this->assertSame('a-prefix-mariadb-primary-database-for-th-258d9-sfset', $manifest['metadata']['name']);
    }

    public function testRunWithLongPrefixBoundsTheLabelsAndTheSelectors(): void
    {
        //65 characters, Kubernetes limits the value of a label to 63 characters. The label, its selectors and the
        //selector of the Service in front of these pods must stay equal
        [$sfsSelectors, $podsSelectors, $manifest] = $this->runWithPodName(
            'php-pods-frontend',
            'a-customer-project-deployed-on-a-shared-cluster',
        );

        $bounded = 'a-customer-project-deployed-on-a-shared-cluster-php-pods-2e3a9';
        $this->assertLessThanOrEqual(63, strlen($bounded));

        $this->assertSame([['name' => $bounded]], $sfsSelectors);
        //label `vname` of the pods of the version 2, deleted
        $this->assertSame(
            [['vname' => 'a-customer-project-deployed-on-a-shared-cluster-php-pods-6c545']],
            $podsSelectors,
        );
        //Kubernetes limits the name of a StatefulSet to 52 characters, the Service governing it is unchanged
        $this->assertSame('a-customer-project-deployed-on-a-shared-2e3a9-sfset', $manifest['metadata']['name']);
        $this->assertLessThanOrEqual(52, strlen($manifest['metadata']['name']));
        $this->assertSame(
            'a-customer-project-deployed-on-a-shared-cluster-php-pods-frontend',
            $manifest['spec']['serviceName'],
        );
        $this->assertSame(['name' => $bounded], $manifest['metadata']['labels']);
        $this->assertSame(['name' => $bounded], $manifest['spec']['selector']['matchLabels']);
        $this->assertSame(
            [
                'name' => $bounded,
                'vname' => 'a-customer-project-deployed-on-a-shared-cluster-php-pods-09dbf',
            ],
            $manifest['spec']['template']['metadata']['labels'],
        );
    }

    /**
     * @return array<string, array{0: UpgradeStrategy, 1: int, 2: string, 3: bool, 4: array<string, mixed>}>
     */
    public static function upgradeStrategiesProvider(): array
    {
        $rolling = ['type' => 'RollingUpdate'];
        $onDelete = ['type' => 'OnDelete'];

        return [
            'rolling upgrade, 1.30' => [UpgradeStrategy::RollingUpgrade, 2, '1.30', false, $rolling],
            'rolling upgrade, 1.36' => [UpgradeStrategy::RollingUpgrade, 2, '1.36', false, $rolling],
            'rolling upgrade, 1.37' => [
                UpgradeStrategy::RollingUpgrade,
                2,
                '1.37',
                false,
                ['type' => 'RollingUpdate', 'rollingUpdate' => ['maxUnavailable' => 2]],
            ],
            //Kubernetes refuses 0, the default value in a PaaS file
            'rolling upgrade, 1.37, without unavailable pod' => [
                UpgradeStrategy::RollingUpgrade,
                0,
                '1.37',
                false,
                $rolling,
            ],
            'recreate, 1.30' => [UpgradeStrategy::Recreate, 2, '1.30', false, $onDelete],
            'recreate, 1.37' => [UpgradeStrategy::Recreate, 2, '1.37', false, $onDelete],
            'on delete, 1.30' => [UpgradeStrategy::OnDelete, 2, '1.30', false, $onDelete],
            'on delete, 1.37' => [UpgradeStrategy::OnDelete, 2, '1.37', false, $onDelete],
            'update, rolling upgrade, 1.36' => [
                UpgradeStrategy::RollingUpgrade,
                2,
                '1.36',
                true,
                ['type' => 'RollingUpdate', 'rollingUpdate' => ['maxUnavailable' => null]],
            ],
            'update, rolling upgrade, 1.37' => [
                UpgradeStrategy::RollingUpgrade,
                2,
                '1.37',
                true,
                ['type' => 'RollingUpdate', 'rollingUpdate' => ['maxUnavailable' => 2]],
            ],
            'update, rolling upgrade, 1.37, without unavailable pod' => [
                UpgradeStrategy::RollingUpgrade,
                0,
                '1.37',
                true,
                ['type' => 'RollingUpdate', 'rollingUpdate' => ['maxUnavailable' => null]],
            ],
            'update, recreate, 1.37' => [
                UpgradeStrategy::Recreate,
                2,
                '1.37',
                true,
                ['type' => 'OnDelete', 'rollingUpdate' => null],
            ],
            'update, on delete, 1.30' => [
                UpgradeStrategy::OnDelete,
                2,
                '1.30',
                true,
                ['type' => 'OnDelete', 'rollingUpdate' => null],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $expectedStrategy
     */
    #[DataProvider('upgradeStrategiesProvider')]
    public function testRunWritesTheUpdateStrategyOfTheStatefulSet(
        UpgradeStrategy $upgradeStrategy,
        int $maxUnavailablePods,
        string $versionLevel,
        bool $isUpdate,
        array $expectedStrategy,
    ): void {
        $cd = $this->createStub(CompiledDeploymentInterface::class);
        $cd->method('foreachPod')
            ->willReturnCallback(
                function (callable $callback) use ($cd, $upgradeStrategy, $maxUnavailablePods): Stub {
                    $callback(
                        new Pod(
                            name: 'database',
                            replicas: 3,
                            containers: [new Container('mariadb', 'registry.hub.docker.com/library/mariadb', '11')],
                            maxUpgradingPods: 4,
                            maxUnavailablePods: $maxUnavailablePods,
                            upgradeStrategy: $upgradeStrategy,
                            isStateless: false,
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
            $previous = new StatefulSet(['metadata' => ['name' => 'a-prefix-database-sfset']]);
        }

        $manifest = [];
        $sfsRepo = $this->createMock(StatefulSetRepository::class);
        $sfsRepo->method('setLabelSelector')->willReturnSelf();
        $sfsRepo->method('first')->willReturn($previous);
        $sfsRepo->expects($this->once())
            ->method('apply')
            ->willReturnCallback(
                function (StatefulSet $model) use (&$manifest): array {
                    $manifest = $model->toArray();

                    return ['foo'];
                }
            );

        $pRepo = $this->createStub(PodRepository::class);
        $pRepo->method('setLabelSelector')->willReturnSelf();
        $pRepo->method('find')->willReturn(new PodCollection([]));

        $kubeClient = $this->createStub(KubeClient::class);
        $kubeClient->method('__call')->willReturnMap([
            ['statefulsets', [], $sfsRepo],
            ['pods', [], $pRepo],
        ]);

        $promise = $this->createMock(PromiseInterface::class);
        $promise->expects($this->once())->method('success')->with(['foo']);
        $promise->expects($this->never())->method('fail');

        new StatefulSetsTranscriber('paas.east.teknoo.net', $versionLevel)->transcribe(
            compiledDeployment: $cd,
            client: $kubeClient,
            promise: $promise,
            defaultsBag: $this->createStub(DefaultsBag::class),
            namespace: 'default_namespace',
            useHierarchicalNamespaces: false,
        );

        $this->assertSame($expectedStrategy, $manifest['spec']['updateStrategy']);
        $this->assertArrayNotHasKey('strategy', $manifest['spec']);
    }
}
