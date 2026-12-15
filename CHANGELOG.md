# Teknoo Software - PaaS - Change Log

## [5.11.10] - 2026-12-15
### Stable Release
#### Fix
- Kubernetes: the upgrade strategy of a stateful pod is applied, it was written in a field ignored by Kubernetes. With
  `on-delete`, pods are no longer replaced until they are deleted.
- Kubernetes: with `rolling-upgrade`, `max-upgrading-pods` (1 by default) is the number of replicas of a stateful pod
  upgraded by a deployment (`partition`). The others keep the previous version.
- Kubernetes 1.37+: `max-unavailable-pods` is applied to stateful pods, when it is greater than 0.
- Kubernetes: a stateless pod already deployed with `rolling-upgrade` can be changed to `recreate`, Kubernetes refused
  the update.
- Kubernetes: the running jobs of a scheduled job are no longer killed by a new deployment. They are cleaned after their
  `shelf-life`, and kept when it is `null`. A job with the concurrency `forbid` can overlap once after a deployment.
- Kubernetes 1.32+: pods using a volume of the section `volumes` are no longer refused, its `local-path` was written as an
  absolute `subPath`.
- Kubernetes: jobs with `success-on` or `fail-on` are no longer refused because of the exit code `0`. Another code in
  `success-on` is refused when the configuration is read: Kubernetes restarted the job without end.

#### Docs
- Document `disable-user-isolation`, required to use NFS volumes from Kubernetes 1.36.

## [5.11.9] - 2026-11-25
### Stable Release
#### Fix
- Require Teknoo Recipe 7.3.4+

## [5.11.8] - 2026-11-23
### Stable Release
#### Fix
- Full Support Teknoo Kubernetes Client 2.2 and Guzzle 8

## [5.11.7] - 2026-11-10
### Stable Release
#### Fix
- Remove doctrine/common

## [5.11.5] - 2026-10-26

**Fixes**
- `AccountType`: with `namespaceIsReadonly`, the fields `namespace` and `prefix_namespace` are disabled, not only
  read-only in the page: a submitted namespace is ignored

## [5.11.4] - 2026-10-25

**Fixes**
- Issue with PHPStan bcbreacj in patch version
- Fix PHPdoc abour Account::verifyAccessToUse

## [5.11.3] - 2026-10-23

**Evolutions**
- Hooks: `AbstractHook` passes the called command, without its options, as second argument of the success of the
  promise.
- `HookingDeployment` logs the command called by the hook in the history, under the key `hook_command` (`null` if the
  hook does not provide it), next to `hook_output`.

## [5.11.2] - 2026-10-21

**Security**
- Admin: the routes deleting an account, a project or a job (`_teknoo_paas_admin_account_delete`,
  `_teknoo_paas_admin_project_delete` and `_teknoo_paas_admin_job_delete`) check the CSRF token
  `teknoo_east_paas_admin_delete`, with the step `CheckCsrfToken` of East Common 4.8, and accept also `POST` and
  `DELETE` requests. The token is read from the field `_token` of the body, or else of the query string, an invalid or
  a missing token returns a 403 error. Links must add the token
  (`_token: csrf_token('teknoo_east_paas_admin_delete')`), applications redefining these routes must add the default
  `csrfTokenId` themselves. The Symfony CSRF protection must be enabled (`framework.csrf_protection`), else these
  routes return a 500 error. The check can be disabled when importing routes, with the default `csrfTokenId: ~`.

**Fixes**
- Doctrine ODM: remove the inheritance type `COLLECTION_PER_CLASS` of `Account`, `Cluster`, `Job` and `Project`,
  deprecated by Doctrine ODM 2.17 without replacement (each class is already mapped to its own collection, no
  migration needed).
- `teknoo:paas:run_job` is named in its tag to be lazy.

**Evolutions**
- Requires `teknoo/east-foundation` 9.4, `teknoo/east-common` 4.8 and `teknoo/states` 7.1.12.
- Requires `teknoo/bridge-phpdi-symfony` 7.2 in dev.

## [5.11.0] - 2026-10-20
### Stable Release

**Evolutions**
- Docker Compose: the modes of the pushed files are set by prefix of their path, with the new DI parameters
  `teknoo.east.paas.docker-compose.files.modes` (`secrets/` => `0600`, `configs/` => `0644` by default, the longest
  prefix wins, a configured mapping replaces the default one) and `teknoo.east.paas.docker-compose.files.default_mode`.

**Fixes**
- Docker Compose: the files of the maps (`configs/`) are pushed in `0644`, no longer in `0640`, to be readable by a
  container running as another user than the owner of the files.

## [5.10.1] - 2026-10-19
### Stable Release

**Evolutions**
- Docker Compose: before any change on the host, the deploy playbook checks the tools required by the jobs and fails
  with an explicit message when one is missing: with scheduled jobs, `flock`, a `date` accepting `-d @<seconds>` and
  `docker` in the `PATH` of the crontab entries (`/usr/local/bin:/usr/bin:/bin`, a `docker` in `/snap/bin` is not
  found by cron), and `timeout` with a job (during-deployment or scheduled) with a time limit. Until now, only
  `crontab` was checked: a during-deployment job failed after the update of the stack, and a scheduled job failed at
  each run, the error being only written in its `events.log`.
- Docker Compose: the entries of `AccumulatorInterface::getScheduledJobs()` gain the key `timeout`, the time limit of
  a completion (`0` for none), to implement in a custom accumulator and to use in a custom deploy playbook template.

**Documentation**
- New `docker-compose.scheduled-jobs.md`: the scheduled jobs on a Docker Compose host, with the workflows and the
  diagrams of the deployment, of a tick of `east-paas-cron.sh` and of a completion of `east-paas-pod.sh`, the files on
  the host, the schedule options compared to Kubernetes and the operating.
- `docker-compose.deployment.md`: the scheduled jobs are summarized, with a link to the new document, and the tools
  checked by the deploy playbook are listed.

## [5.10.0] - 2026-10-17
### Stable Release

**Evolutions**
- Docker Compose: the scheduled jobs are deployed, with a crontab entry per job pod for the SSH user. They behave like
  a Kubernetes CronJob, `schedule-options` included. A schedule `@every <duration>` is still not supported: the job
  is not deployed, with a warning.
- Docker Compose: new prerequisites on a host with scheduled jobs: `crontab` (`cron` or `cronie`), `flock`
  (util-linux), a `date` accepting `-d @<seconds>` (GNU coreutils or busybox), `timeout` for a time limit and `tzdata`
  for a time zone.
- Docker Compose: new method `AccumulatorInterface::getScheduledJobs()` and new placeholder `{% paasScheduledJobs %}`,
  to implement in a custom accumulator and to use in a custom deploy playbook template.

**Fixes**
- Docker Compose: the time limit of a during-deployment job stops its container, not only the client of
  `docker compose run`.
- Docker Compose: a during-deployment job with a pod of several containers can run.
  `AccumulatorInterface::getJobsToRun()` no longer lists the sidecars as runs and gains the key `services`.

## [5.9.0] - 2026-10-16
### Stable Release

**Evolutions**
- Compilation: several compilers can be registered on a same pattern of a version of the PaaS file. The method `add()`
  of the compilers collection is now declared by `CompilerCollectionInterface`:
  `add(array $versions, string $pattern, CompilerInterface $compiler, bool $reset = true): void`. With `$reset`, the
  default, the compiler replaces the compilers registered on this pattern, at the same position, as before. Without,
  it is added after them, or in a new pattern after all the others. The compilers of a pattern are called in their
  order of registration, each one with the section of the PaaS file matching the pattern: the changes made by a
  compiler to its definitions are not seen by the next one. The extenders of a pattern are called in the same order,
  each one on the section extended by the previous ones. An extension can so add a compiler on `[pods]`, called after
  the stock `PodCompiler`, by decorating the collection:
  ```php
  CompilerCollectionInterface::class => decorate(
      static function (CompilerCollectionInterface $previous, ContainerInterface $container): CompilerCollectionInterface {
          $previous->add(['v1.2'], '[pods]', $container->get(MyCompiler::class), false);

          return $previous;
      }
  ),
  ```
- The collection yields now, for each version and each pattern, a list of compilers, and the `Conductor` expects this
  shape (`array<string, array<string, CompilerInterface[]>>`). A custom implementation of `CompilerCollectionInterface`
  must implement `add()` and yield lists of compilers.
- Jobs: `JobCompiler::isValidSchedule()` and `JobCompiler::buildScheduleOptions()` are public, to let an extension
  building its own `Job` objects validate their `schedule` and their `schedule-options` like the compiler does, with
  the same errors (`teknoo.east.paas.error.recipe.job.invalid-schedule-option:<job>:<option>`, code 400).

## [5.8.1] - 2026-10-15
### Stable Release

**Fixes**
- Quotas: the quantities with decimals are read like Kubernetes reads them, with integers only, the result being rounded
  up to the byte or to the millicore. Until now, the number was truncated before applying its suffix (`1.5Gi`, and the
  `1.500Gi` written by East PaaS, were read as `1Gi`, `0.5Gi` as `0`) and a cpu was truncated by a float (`1.001` was
  read as `1000m`): an account plan or a `paas.quotas` entry with decimals, and every relative quota (`50%`), lost up
  to a whole unit. A memory quantity is also written without loss: its notation with 3 decimals (`1.500Gi`, `2Gi`) is
  kept only when it is exact, else the value is written in the largest unit where it is whole, or in bytes. A limit
  of `1200Mi` was written `1.172Gi`, read by Kubernetes as `1200.128Mi`, more than reserved: a container reserving
  exactly the remaining quota was refused by the namespace's ResourceQuota. It is now written `1200Mi`. Automatic
  reservations whose bytes are not a whole number of the unit with 3 decimals are written in bytes (`171798691`
  instead of `163.840Mi`).
- Quotas: a relative `requires` of a quota defined in the PaaS file (`paas.quotas`) is computed from the `requires` of
  the account's quota, and not from its `capacity` anymore. With an account's quota `cpu` of capacity `4` and requires
  `2`, the entry `{capacity: '50%', requires: '50%'}` was given a requires of `2` (the requests of the deployment
  could exceed the requests allowed by the account), it is now `1`. An entry without `requires` takes its relative
  capacity as requires, also computed from the account's `requires`. When `paas.quotas` has several entries of the
  same type, a relative `requires` of an entry is computed from the `requires` of the previous one. Nothing changes
  when neither the account's quota nor a previous entry of the same type has a `requires` different from its capacity.
- Quotas: a quota defined in the PaaS file (`paas.quotas`) with a relative `capacity` and/or a relative `requires` is
  refused when its `requires`, once computed, is above its `capacity`, like a quota with absolute values. With an
  account's quota `cpu` of capacity `4`, the entry `{capacity: '1', requires: '50%'}` was accepted with a requires of
  `2` above its capacity `1`, and a next entry of the same type was computed from this inconsistent quota. The
  compilation fails now with the error already returned for absolute values ("the capacity of the quota `cpu` must be
  bigger of require", code 400). A `requires` equal to the `capacity` is still accepted.
- Quotas: the remaining requires of a quota are compared with the `require` of a container, multiplied by its replicas,
  and not anymore with its `limit`. A container whose require fits in the remaining requires but whose limit does not
  (remaining requires `500m`, `require: 100m` and `limit: 1`) was refused with an error contradicting the values
  (`remaining available capacity to require [...] is 500m, but current requires 100m`). It is now accepted and the
  remaining requires are decreased by its require. The remaining capacity is still compared with the limit, and a
  require above the remaining requires is still refused with the same error. A relative require above `100%`, never
  validated by the old check, is now refused with the existing `not a valid percentage` error, like a relative limit.
- Kubernetes: the labels `name` and `vname` of the generated objects, and the selectors on them (`matchLabels`,
  `selector` of a Service, label selectors to find the previous Deployment or StatefulSet, or the pods to recreate),
  are limited to 63 characters, like Kubernetes requires. Until now, with a long prefix or long names, they were
  written unbounded and Kubernetes refused the objects when they were applied, after the first objects were applied.
  A longer value is truncated and suffixed by a short hash of the full value, stable between deployments and
  identical in the label and in its selectors. Values which fit are unchanged.
- Kubernetes: the name of a Job is limited to 63 characters and the name of a StatefulSet to 52 characters, suffixes
  `-job` and `-sfset` included, like Kubernetes requires: the name of a Job is copied in the labels `job-name` and
  `batch.kubernetes.io/job-name` of its pods, and the StatefulSet controller writes on its pods the label
  `controller-revision-hash`, the name of the StatefulSet followed by a dash and a hash of up to 10 characters, and a
  label is limited to 63 characters. Until now, with a long prefix or long names, the Job was refused when it was
  applied and the pods of the StatefulSet could not be created. A longer name is truncated and suffixed by a short hash
  of the full name, stable between deployments, like the name of a CronJob. Names which fit are unchanged. The previous
  Job is found, and deleted, by this bounded name. The labels, the selectors and the `serviceName` of a StatefulSet are
  not changed: the previous StatefulSet and its pods are still found, and it stays governed by the same Service.
- Kubernetes: the annotation `teknoo.east.paas.version` of the Jobs and of the CronJobs is incremented at each
  deployment, like for the Deployments and the StatefulSets. Until now, the previous Job or CronJob was searched with a
  label value never written on it (its label `name` is the name of the job, shared by the objects of all its pods), it
  was never found and the version stayed `v1`. The previous object of each pod of a job is now found by its name. The
  manifests and their labels are not changed by this fix, the previous Job or CronJob is still deleted before being
  recreated.
- Tests: the tests of the retry, on destruction, of a failed removal of a credentials directory
  (`EphemeralCredentialsRunnerTest`, Kubernetes `FactoryTest`) did not pass with `xdebug.mode=develop`: Xdebug keeps a
  copy of the variables of the frames of the last thrown exceptions, the tested object was not destroyed by its
  `unset()`. It is now held by an `ArrayObject` of the test and removed from it, which releases its last reference in
  every Xdebug mode (`develop`, `coverage`, `debug`, `off`).

## [5.8.0] - 2026-10-09
### Stable Release

**Fixes**
- Validation: a value containing a `&` (`test -f /tmp/ok && exit 0`, `mysql://db/app?charset=utf8&serverVersion=11`)
  does not fail the validation of the PaaS file anymore. The value is passed unchanged to the compiler.
- Kubernetes: the volumes (persistent, secret, map or imported) of a container whose image is not built by East PaaS
  (its image is not declared in `images:` and it has no embedded volume) are declared in the pod's `spec.volumes`.
  Until now, they were only mounted in the container and Kubernetes refused the pod
  (`volumeMounts[0].name: Not found`).
- Kubernetes: a volume mounted by several containers of a same pod is declared once in the pod's `spec.volumes`. Two
  different volumes mounted with the same name in a same pod are refused with an explicit error, instead of a manifest
  refused by Kubernetes or a volume silently mounted in place of another.
- Docker Compose: an imported volume (`from:`) mounted in a container whose image is not built by East PaaS is
  populated from the image pushed on the registry.
- Docker Compose: a scheduled job (`planning: scheduled`) is not supported on a Docker Compose host. It is still not
  deployed, but a warning is added to the deployment's result instead of being ignored silently. The documentation
  and the `symfony/scheduler` suggestion, which claimed these jobs were run by the worker, are fixed.
- Documentation: the cron expression of the examples is a valid Kubernetes schedule (`'0 */3 * * *'`).

**Evolutions**
- PaaS file `v1.2`: a scheduled job accepts the optional `schedule-options` (only on Kubernetes, they have no effect on
  a Docker Compose host, where scheduled jobs are not supported). An option not defined keeps the Kubernetes's default
  behavior, the CronJob of a job without options is unchanged:
  ```yaml
  jobs:
    backup:
      planning: scheduled
      schedule: '17 3 * * *'
      schedule-options:
        time-zone: 'Europe/Paris'   # spec.timeZone, a time zone of the IANA database (Kubernetes 1.27 or later)
        concurrency: forbid         # spec.concurrencyPolicy: allow, forbid or replace
        starting-deadline: 300      # spec.startingDeadlineSeconds
        successful-history: 3       # spec.successfulJobsHistoryLimit
        failed-history: 1           # spec.failedJobsHistoryLimit
        suspend: false              # spec.suspend
  ```
  These options are also validated by the compiler, for jobs defined in a library (`extends`).
- Jobs: the `schedule` of a scheduled job is validated during the compilation, like Kubernetes does: 5 fields
  (minute, hour, day of month, month, day of week, with `*`, `?`, values, names, ranges, steps and lists), or a
  descriptor (`@yearly`, `@annually`, `@monthly`, `@weekly`, `@daily`, `@midnight`, `@hourly`, `@every <duration>`).
  An invalid schedule (6 fields, a time zone `CRON_TZ=`, a value out of range, ...) fails the compilation
  (`teknoo.east.paas.error.recipe.job.invalid-schedule:<job>`) instead of failing when the CronJob is applied.
- Kubernetes: the name of a CronJob is limited to 52 characters, like Kubernetes requires. A longer name is truncated
  and suffixed by a short hash of the full name, stable between deployments. Names which fit are unchanged.

**Notes**
- `concurrency`, `failed-history`, `schedule-options`, `starting-deadline`, `successful-history`, `suspend` and
  `time-zone` become keys of the PaaS file: like the other keys, they can not be used anymore as names of pods,
  containers, volumes, jobs, services, ingresses, images, builds, maps or secrets.

## [5.7.4] - 2026-10-08
### Stable Release

**Fixes**
- Symfony 8.1 is supported alongside 6.4 and 7.4 (its YAML dumper writes empty mappings as `{}`: the test suite and
  the static analysis now pass with it).

**Evolutions**
- Upgrade to Behat 4

## [5.7.3] - 2026-09-28
### Stable Release

**Security**
- Kubernetes: a cluster's token which is an url (`ftp://`, `phar://`, `data:`, ...) is refused
  (`TokenFileNotAllowedException`), even if `teknoo.east.paas.kubernetes.token.allow_file` is enabled. Until now, the
  worker could connect to this url to check if it exists, and, depending on the version of `teknoo/kubernetes-client`,
  read it and send its content as bearer token to the cluster's address.

## [5.7.2] - 2026-09-28
### Stable Release

**Fixes**
- Docker Compose: the per-run working directory (secrets, TLS keys, inventory) is also removed when the run fails
  before starting `ansible-playbook`.
- Kubernetes: an error while building the client now fails the stage (deploy or expose) instead of being thrown out
  of the driver.

**Security**
- Cluster credentials written on the worker are removed at the end of each stage, instead of at the end of the worker
  process. Until now, every job left them in `teknoo.east.paas.worker.tmp_dir`, forever if the worker was killed:
  - Kubernetes: CA certificate, client certificate and client key.
  - Docker Compose: SSH private key and `known_hosts`.
- Kubernetes: these files were readable by all users of the worker host (mode `0555`), they are now in mode `0600`.
- Each Kubernetes client and each Docker Compose runner writes its credentials files in its own private directory
  (mode `0700`, random name): they are never readable by other users, even before their mode is applied.
- Kubernetes: a cluster's token which is the path of a file of the worker is refused (`TokenFileNotAllowedException`).
  The Kubernetes client reads such a file and sends its content as bearer token to the cluster's address. The new DI
  parameter `teknoo.east.paas.kubernetes.token.allow_file` (default `false`) allows it, for workers whose clusters
  are not configured by users.

**Evolutions**
- Kubernetes: new `Contracts\ScopedClientFactoryInterface` (extends `ClientFactoryInterface`), whose `withClient()`
  lends a client to a callback and then removes its credentials files. The driver uses it when available, with a new
  client for each stage. Other `ClientFactoryInterface` implementations work as before.
- Docker Compose: `RunnerFactory` returns an `EphemeralCredentialsRunner`, which owns the credentials files and removes
  them after the run. A runner is single-use: a second `run()` fails with a `BadTempFileException`.
- Constructors changed:
  - `Kubernetes\Factory`: a `FilesystemOperator` is the first argument and `tmpDir` the second, `tmpNameFunction` is
    replaced by `directoryNameFactory`.
  - `DockerCompose\RunnerFactory`: `keyFileNameFactory` is replaced by `directoryNameFactory`.
- The Kubernetes infrastructure requires `league/flysystem-local`, like the Docker Compose one.
- Require `teknoo/states` 7.1.11+ and `teknoo/recipe` 7.3+, and `teknoo/kubernetes-client` 2.1+ for tests.

**Documentation**
- `docker-compose.deployment.md`: lifetime of the SSH key, the `known_hosts` file and the working directory.
- `example.symfony.md`: new DI parameter `teknoo.east.paas.kubernetes.token.allow_file`.

- Version developed with Claude's assistance (Fable 5.1).

## [5.7.1] - 2026-09-25
### Stable Release
- Fix `ClusterType`: a locked cluster could not be saved, its environment and identity loaded from the database were
  never `==` to the ones rebuilt from the form. The lock compares now their string representation.

## [5.7.0] - 2026-09-25
### Stable Release
- Add the PaaS configuration version `v1.2`, a superset of `v1.1`, and the new default version when `paas.version` is
  not defined in the `.paas.yaml` file, with two shortcuts to expose pods:
  - `services` in a container (`pods.<pod>.containers.<container>.services`), a list of services (only `internal`,
    `protocol`, `ports`, `ingress` and `enhancements` are allowed). The `PodCompiler` completes the `listen` list of
    the container with ports' targets and forwards the services to the `ServiceCompiler`, with a generated name
    (`{pod}-{container}`, then `{pod}-{container}-2`, ...) and the `pod` option set.
  - `ingress` in a service (in the top-level `services` map or in a container's `services` list), an ingress
    definition without `service` (the enclosing service is used, on the optional `port` or its first listened port),
    forwarded by the `ServiceCompiler` to the `IngressCompiler` with the service's name.
  - A `v1.1` file with explicit `services` and `ingresses` produces the same compiled deployment than a `v1.2` file
    using these shortcuts.
  - `ingress` is now a reserved key in the `.paas.yaml` file (like `services` or `ingresses`), whatever the version.
  - `CompiledDeployment::addService()` and `addIngress()` throw now an `AlreadyDefinedException` (HTTP 400) when a
    service or an ingress with the same name is already defined, instead of silently overriding it.
  - `PodCompiler` accepts a `ServiceCompiler` and `ServiceCompiler` accepts an `IngressCompiler` as optional
    constructor argument, `PodCompiler::processSetOfPods()` requires now the `JobWorkspaceInterface` instance.
- Add a `docker-compose` cluster driver to deploy a `CompiledDeployment` to a plain `Docker` host as a
  `Compose Specification` stack, instead of `Kubernetes`.
  - Registered under cluster `type: docker-compose`; SSH credentials taken from the cluster `identity`. The cluster's
    address must begin by `https:` only for `Kubernetes` clusters.
  - Connects to the remote host over `SSH` and applies the deployment via `Ansible` playbooks (one per stage). The
    run is non-interactive, with a strict host key checking against a `known_hosts` built from
    `ClusterCredentials::getCaCertificate()` when provided (disabled otherwise). The per-run working directory
    (secrets, TLS keys, inventory) is removed from the worker after the run. Neither the `community.docker`
    collection nor the Python Docker SDK are needed.
  - Compose file:
    - `deploy.resources` uses the Compose keys and units (`cpus: 0.5`, `memory: 64M`).
    - Secrets and maps are emitted one Compose `secrets:` / `configs:` entry per key, their volumes are mounted as
      `<mount-path>/<key>` like on Kubernetes.
    - Variables read from secrets / maps (`from-secrets`, `import-secrets`, `from-maps`, `import-maps`) are resolved
      into a per-container `env_file` (`secrets/<pod>-<container>.env`, mode 0600). A non-`map` secret provider
      fails the deployment, a missing key gives an empty variable.
    - Each PaaS service name is a DNS alias of its pod's Compose service. UDP services publish `/udp` ports. A
      service on a replicated pod does not publish host ports (a warning is stored in the job's history).
      `deploy.replicas` is only set on the pod's anchor service.
    - Pods are attached to a dedicated network `<project>-private`, not `internal` by default.
    - Healthchecks get a `timeout: 5s`.
  - Jobs honour `completions` (one sequential run each), `time-limit` (`timeout`) and the success exit codes.
  - `resetOnDeployment` volumes are removed after a `docker compose down`.
  - Exposes HTTP(S) services through `Traefik v3` using a watched dynamic-configuration directory and a
    connect-per-project network model (other services use host ports):
    - Backends target the pod's Compose service and container port through `<pod>.<project>-private`.
    - Router / service / serversTransport names are prefixed by the project name.
    - A `serversTransport` is generated for HTTPS backends with `insecure_skip_verify`.
  - New DI parameters under `teknoo.east.paas.docker-compose.*` (ansible binary, timeout, deploy root, network
    driver, `network.internal` (default `false`), Traefik container/dirs/entrypoints/certresolver,
    `traefik.certs_mount_dir` (default `traefik.certs_dir`), https backend verify), all optional with defaults.
  - See `documentation/docker-compose.deployment.md` and `documentation/traefik.ingress.md` (with the registry
    login and certificates bind-mount prerequisites).
  - Tests: `compose.yaml` is validated with `docker compose config` when Docker is available, the golden files can
    be regenerated with `DUMP_COMPOSE=1`.
  *(This feature has been written assisted by Local AI and Claude)*
- Add the `disable-user-isolation` key in `defaults` (default `0`) to disable the host users isolation
  (`hostUsers: false`, on Kubernetes 1.36+).
- `RunJob`: add a warning in the job's history when a timeout (git cloning, image building, Docker Compose,
  Kubernetes or hooks) is bigger than `teknoo.east.paas.worker.time_limit`, the worker being stopped before.
  - New steps `CheckTimeouts` and `CheckHooksTimeouts`.
  - New `TimeoutAwareHookInterface::checkTimeLimit()`, implemented by `AbstractHook`.
  - `CompiledDeploymentInterface::foreachHook()` passes now the hook's name to the callback.
- Fix "Nesting level too deep" when saving a `Job`: the mongodb extension 2.x refuses BSON documents nested deeper
  than 100 levels. The job history is now limited to `Job::HISTORY_LIMIT` (90) entries; existing longer histories
  are truncated on their next update, no migration needed.
- `ImageWrapper`: when an image or a volume failed to build after another one had succeeded, its error output was
  lost and the job ended with an empty result. The promise is now reset before failing.
- Fix documentation examples: `paas.resources` was never accepted by the validator, it is `paas.quotas` (with
  `requires` instead of `require`).
- Require `phpseclib/phpseclib` v4.
- Improve logs.

## [5.7.0-beta15] - 2026-09-24
### Beta Release
- `ImageWrapper`: when an image or a volume failed to build after another one had succeeded, its error output was
  lost and the job ended with an empty result (an `AlreadyCalledPromiseException` without message). The promise is
  now reset before failing.

## [5.7.0-beta14] - 2026-09-23
### Beta Release
- `RunJob`: add a warning in the job's history when a timeout (git cloning, image building, Docker Compose,
  Kubernetes or hooks) is bigger than `teknoo.east.paas.worker.time_limit`, the worker being stopped before.
  - New steps `CheckTimeouts` and `CheckHooksTimeouts`.
  - New `TimeoutAwareHookInterface::checkTimeLimit()`, implemented by `AbstractHook`.
  - `CompiledDeploymentInterface::foreachHook()` passes now the hook's name to the callback.

## [5.7.0-beta13] - 2026-09-14
### Beta Release
Docker Compose driver: make a real `docker compose` / Traefik v3 / Ansible run work (the generation was only
checked against golden files).

- Compose file
  - `deploy.resources` now uses the Compose keys and units (`cpus: 0.5`, `memory: 64M`), Compose refused the
    Kubernetes ones (`cpu: 500m`, `memory: 64Mi`).
  - Secrets and maps are emitted one Compose `secrets:` / `configs:` entry per key, and their volumes are
    mounted as `<mount-path>/<key>` like Kubernetes (they were mounted as a single `key=value` file under
    `/run/secrets/`).
  - Variables read from secrets / maps (`from-secrets`, `import-secrets`, `from-maps`, `import-maps`) were
    dropped: they are resolved into a per-container `env_file` (`secrets/<pod>-<container>.env`, mode 0600).
    A non-`map` secret provider fails the deployment, a missing key gives an empty variable.
  - Each PaaS service name is a DNS alias of its pod's Compose service. UDP services publish `/udp` ports. A
    service on a replicated pod does not publish host ports (a warning is stored in the job History instead
    of failing `docker compose up`). `deploy.replicas` is only set on the pod's anchor service.
  - The dedicated network is named `<project>-private` and is no longer `internal: true` by default (pods had
    no egress): new parameter `teknoo.east.paas.docker-compose.network.internal` (default `false`).
  - Healthchecks get a `timeout: 5s`.
- Traefik
  - Backends target the pod's Compose service and container port through `<pod>.<project>-private` (they
    targeted the PaaS service name and listen port, unresolvable under Compose).
  - Router / service / serversTransport names are prefixed by the project name (Traefik rejects duplicated
    names between the files of its watched directory).
  - The `serversTransport` used for HTTPS backends with `insecure_skip_verify` is now generated.
  - `tls.certificates` use the certificates directory as seen by Traefik: new parameter
    `teknoo.east.paas.docker-compose.traefik.certs_mount_dir` (default `traefik.certs_dir`).
- Ansible
  - `resetOnDeployment` volumes: `docker compose down` before `docker volume rm` (a used volume cannot be
    removed); the `community.docker` collection and the Python Docker SDK are no longer needed.
  - Jobs honour `completions` (one sequential run each), `time-limit` (`timeout`) and the success exit codes.
  - The parent directories of the pushed files are created (`copy` does not create them).
  - The run is non-interactive: no colors, strict host key checking against a `known_hosts` built from
    `ClusterCredentials::getCaCertificate()` when provided, disabled otherwise (Ansible prompted and hung).
  - The per-run working directory (secrets, TLS keys, inventory) is removed from the worker after the run.
- API: `Accumulator` gains `addNetworkAlias()`, `addTraefikServersTransport()`, `addWarning()` /
  `getWarnings()`, `getJobsToRun()` returns structured runs; `RunnerFactory`'s runner builder receives the
  `known_hosts` path as fifth argument; `SymfonyProcessRunner` accepts `knownHostsFile`; unused
  `CommonTrait::cleanResult()` removed.
- Documentation of the driver and of the Traefik ingress aligned with the implementation (no
  `NetworkTranscriber`, host ports instead of Traefik TCP/UDP routers, registry login and certs bind-mount
  prerequisites, unused credentials fields).
- Tests: `compose.yaml` is validated with `docker compose config` when Docker is available, the golden files
  can be regenerated with `DUMP_COMPOSE=1`, unit tests cover the whole `DockerCompose` infrastructure.

## [5.7.0-beta12] - 2026-09-14
### Beta Release
- Fix "Nesting level too deep" when saving a `Job`: the mongodb extension 2.x refuses BSON documents nested deeper
  than 100 levels, and the history chain (`History.previous`, one embedded level per entry) was kept at 150 entries.
  The job history is now limited to `Job::HISTORY_LIMIT` (90) entries; existing longer histories are truncated on
  their next update, no migration needed.

## [5.7.0-beta11] - 2026-09-12
### Beta Release
- Add the PaaS configuration version `v1.2`, a superset of `v1.1`, with two shortcuts to expose pods:
  - `services` in a container (`pods.<pod>.containers.<container>.services`), a list of services (only `internal`,
    `protocol`, `ports`, `ingress` and `enhancements` are allowed). The `PodCompiler` completes the `listen` list of
    the container with ports' targets and forwards the services to the `ServiceCompiler`, with a generated name
    (`{pod}-{container}`, then `{pod}-{container}-2`, ...) and the `pod` option set.
  - `ingress` in a service (in the top-level `services` map or in a container's `services` list), an ingress
    definition without `service` (the enclosing service is used, on the optional `port` or its first listened port),
    forwarded by the `ServiceCompiler` to the `IngressCompiler` with the service's name.
  - A `v1.1` file with explicit `services` and `ingresses` produces the same compiled deployment than a `v1.2` file
    using these shortcuts.
- The default version, when `paas.version` is not defined in the `.paas.yaml` file, is now `v1.2`.
- `CompiledDeployment::addService()` and `addIngress()` throw now an `AlreadyDefinedException` (HTTP 400) when a
  service or an ingress with the same name is already defined (for example an explicit definition and a `v1.2`
  shortcut generating the same name), instead of silently overriding it.
- `ingress` is now a reserved key in the `.paas.yaml` file (like `services` or `ingresses`), whatever the version.
- Fix documentation examples: `paas.resources` was never accepted by the validator, it is `paas.quotas` (with
  `requires` instead of `require`).
- `PodCompiler` accepts a `ServiceCompiler` and `ServiceCompiler` accepts an `IngressCompiler` as optional constructor
  argument, `PodCompiler::processSetOfPods()` requires now the `JobWorkspaceInterface` instance.

## [5.7.0-beta10] - 2026-09-11
### Beta Release
- Improve logs

## [5.7.0-beta9] - 2026-09-09
### Beta Release
- Improve EOL on PK file

## [5.7.0-beta8] - 2026-09-04
### Beta Release
- Improve behavior test about docker compose

## [5.7.0-beta7] - 2026-09-02
### Beta Release
- Add default "disable-user-isolation" to disable host users isolation (on kubernetes 1.36+)

## [5.7.0-beta6] - 2026-08-27
### Beta Release
- Tag Error

## [5.7.0-beta5] - 2026-08-27
### Beta Release
- PHPSecLib v4

## [5.7.0-beta4] - 2026-07-30
### Beta Release
- Fix issue in ConfigMapTranscriber and SecretTranscriber about DockerCompose when the map value has only one key.

## [5.7.0-beta3] - 2026-07-10
### Beta Release
- Fix issue in ClusterType to disable constraint requiring address begin by `https:` if the cluster is not kubernetes

## [5.7.0-beta2] - 2026-07-10
### Beta Release
- Fix issue in ClusterType to disable constraint requiring address begin by `https:` if the cluster is not kubernetes

## [5.7.0-beta1] - 2026-06-22
### Beta Release
- Add a `docker-compose` cluster driver to deploy a `CompiledDeployment` to a plain `Docker` host as a
  `Compose Specification` stack, instead of `Kubernetes`.
  - Connects to the remote host over `SSH` and applies the deployment via `Ansible` playbooks (one per stage).
  - Exposes services through `Traefik v3` using a watched dynamic-configuration directory and a
    connect-per-project network model.
  - Registered under cluster `type: docker-compose`; SSH credentials taken from the cluster `identity`.
- New DI parameters under `teknoo.east.paas.docker-compose.*` (ansible binary, timeout, deploy root, network
  driver, Traefik container/dirs/entrypoints/certresolver, https backend verify) — all optional with defaults.
- See `documentation/docker-compose.deployment.md` and `documentation/traefik.ingress.md`.
*(This feature has been written assisted by Local AI and Claude)*

## [5.6.2] - 2026-06-03
### Stable Release
- Add `HTTPS` as `transport`/`protocol` for services
- If a service use HTTPS, the port implementation is prefixed by `https-`

## [5.6.1] - 2026-05-28
### Stable Release
- At transcribe time each transcriber now reads the actual cluster version via `Client::version()` and clamps
  `version_level` to the lower of (configured, cluster) — opting into 1.36 features against a 1.30 cluster
  silently downgrades to 1.30 behavior.

## [5.6.0] - 2026-05-27
### Stable Release
- Add `teknoo.east.paas.kubernernes.version_level` DI parameter (default `'1.30'`) to target a specific Kubernetes API
  level. Injected into `DeploymentTranscriber`, `StatefulSetsTranscriber`, `JobTranscriber` and `CronJobTranscriber`
  via their new `versionLevel` constructor argument.
- When `version_level` is `>= 1.36`:
  - pod specs include `hostUsers: false` for user-namespace isolation (Kubernetes 1.36+).
- When `version_level` is `>= 1.32`:
  - populated `Volume` mounts are emitted as native image-volume sources (`volumes[].image.reference` with
    `pullPolicy: "Always"`) instead of the previous init-container + `emptyDir` workaround.
- Existing deployments are unaffected: with the default `'1.30'`, generated manifests are identical to 5.5.x.

## [5.5.0] - 2026-05-17
### Stable Release
- Use new `Teknoo\East\Common\Doctrine\IdGenerator\UuidV7Generator` (`infrastructures/doctrine/IdGenerator/`),
  a Doctrine ODM `IdGenerator` returning RFC 4122 UUID v7 strings (time-ordered) via `Symfony\Component\Uid\Uuid::v7()`.
- Doctrine ODM mappings switched from built-in `strategy="UUID"` (v4) to `strategy="CUSTOM"` referencing `UuidV7Generator`.
- Backward compatible with documents already persisted with previous UUID versions: existing ids
  keep loading unchanged (the generator only runs when a new document has no id).
- New optional dependency: `symfony/uid` (declared in `require-dev` and listed under `suggest`;
  applications using the shipped Doctrine ODM mapping must add it to their own `require`).

## [5.4.1] - 2026-04-25
### Stable Release
- Force signing message with symfony
- Parallelize behat

## [5.4.0] - 2026-03-31
### Stable Release
- Migrate to `Tekno East Common` 4.4 and use `EastDataMapper`.

## [5.3.0] - 2026-03-28
### Stable Release
- Migrate to `Tekno East Foundation` 9.2
- Migrate to `AutoTrait`
- Remove `ExportConfigurationsTrait`

## [5.2.2] - 2026-02-20
### Stable Release
- Fix deprecation and use ingressClassName instead ingress.class

## [5.2.1] - 2026-02-15
### Stable Release
- Fix bug with PHP 8.5 in tests

## [5.2.0] - 2026-02-08
### Stable Release
- Fix BC Break introduced into PHPUnit 13.0.1
- Fix issue when provider was defined into ingresses definitions into `paas.yaml`.
- Remove dependencie about `nginx-ingress` into `IngressTranscriber` to allow applications to define
  ingresses annotations about https backed according to defined provider thanks to a callable defined at the DI key 
  `teknoo.east.paas.kubernetes.ingress.backend_annotations_mapper`.
  - If no callable defined, previous behavior with a fallback to the `nginx-ingress` annoations is performed 

## [5.1.2] - 2025-12-22
### Stable Release
- Migrate in Symfony Bundle config files from Resources/config to config.
- Fix methods signatures about Dependency Injection in Symfony Bundle.

## [5.1.1] - 2025-12-19
### Stable Release
- Fix bc break introduced into patch of phpstan and phpunit
- Support PHPStan 2.1.33+
- Support PHPUnit 12.5.1+

## [5.1.0] - 2025-11-08
### Stable Release
- Upgrade to Teknoo State 7.1
- Upgrade to Teknoo Recipe 7.2
- Clean Stated classes

## [5.0.4] - 2025-10-14
### Stable Release
- Fix typo alogirthm to algorithm

## [5.0.3] - 2025-10-13
### Stable Release
- Fix issue with PHPStorm and laminas/laminas-diactoros

## [5.0.2] - 2025-10-02
### Stable Release
- Fix exception thrown instead passed to manager via error in `GetJob`

## [5.0.1] - 2025-08-11
### Stable Release
- Fix PHPStan issues

## [5.0.0] - 2025-08-28
### Stable Release
- Drop support of PHP 8.3
- Requires PHP 8.4
- Support Symfony 6.4.24+ or 7.3+
- Update to Teknoo States 7
- Update to Teknoo Recipe 7
- Update to Teknoo East Foundation 9
- Update to Teknoo East Common 4
- Update to PHPStan 2
- Fix some bugs and QA issues
- Switch license from MIT to 3-Clause BSD

## [4.4.0] - 2025-04-09
### Stable Release
- Drop Support of PHP 8.2
- Drop Support of Doctrine Persistence 3
- Fix bug in compliance with Doctrine Persistence 4

## [4.3.2] - 2025-03-12
### Stable Release
- Add option `shelf-life` to job to define the TTL to keep the executed job after its completion, in second. 
  By default, the value is set to 1h. If the option is set to null, no TTL will be applied.
- Fix behavior, jobs options and conditions require `paas.version` define to `v1.1`. If the PaaS file is set to the `v1`
  version, conditions and jobs are not available, compilers are disabled, conditions are not filtered, and error will be
  thrown by the validator.
- Replace DI parameter `teknoo.east.paas.compilation.yaml_validation.xsd_file` to 
  `teknoo.east.paas.compilation.yaml_validation.xsd_path`.

## [4.3.1] - 2025-03-10
### Stable Release
- Fix CronJob and Job transcribers to delete existant jobs before replace them

## [4.3.0] - 2025-03-08
### Stable Release
- PaaS version update to `1.1`
- Fix issues when different pods use same volumes' names
- For persisted volumes, add `name` option to allow pods to share persistent volume
- Always for persisted volumes, add `write-many` to allow concurrent writting (else only concurrent reading is allowed).
    - By Default, only if `write-many` is not set, the value is set to false when pod's replicas it's set to 1,
      else `write-many`'s default value is at true.
- Fix issues in Kubernetes Pods Transcriber to not define ports when it is empty.
- Add `restart-policy` to pod, with theses available values : `always`, `never` and `on-failure`. For `pods`, this entry
  is optional, and by default is at null. For job's pods, the default value is `never`.
- Add support of `Job` and cronjob:


    #Job
    jobs:
          <job-name>:
              pods: #mandatory, one or several pods. Keep the same syntax like pods
                  <pod name>: 
                       <pod definition>
              extends: <name> #optional to extends a job from the library
              completions: #optional
                  mode: common or indexed #similar to indexed completion in kubernetes
                  count: 3 #to launch 3 jobs
                  time-limit: 10 #time limit in second to set timeout the job (not a pod, but all pods)
                  success-on: [0, 4] #list of exit int status for a successful job
                  fail-on: [0, 4] #list of exit int status for a failed job
                  limit-on: nameof container to listen
              is-parallel: true #To launch 3*2 pods in parallel or sequential
              planning: during-deployment or scheduled
              schedule: 'crontab syntax' only if planning is set to 'scheduled'


- Support conditions in `*.paas.yaml`. Conditions can be used in anywhere in the file, expected scalar value.
    - The pattern is `if{<VARIABLE_NAME><OPERAND><EXPECTED VALUE>}`
        - With `<VARIABLE_NAME>` is a name of a variable passed to the job at its creation
        - `<OPERAND>` must be one of these :
            - `=`
            - `!=`
            - `<`
            - `>`
            - `<=`
            - `>=`
            - `is empty`
            - `isnot empty`
            - `is null`
            - `isnot null`
        - `<EXPECTED VALUE>` any value, can be wrapped by `"` but is not mandatory
    - If the condition is validated, all nodes under the condition will be merged with the parent node, else nodes will
      be dropped.
    - Nested conditions are allowed
        - Example:


      paas: #Dedicated to compiler
        version: v1
        requires:
          - set1
    
      #Defaults
      defaults:
        storage-provider: foo
    
      if{ENV=prod}:
        paas: #Dedicated to compiler
          version: v1.22
          quotas:
            -   category: compute
                type: cpu
                capacity: 3
                requires: 4
                if{PROVIDER=AWS}:
                  capacity: 2
                  requires: 1


## [4.3.0-beta4] - 2025-03-07
### Beta Release
- Fix `write-many` behavior, by default it is at false when replica is to one, else it set to true. The defined value by
 developpers is always kept and used by PaaS.

## [4.3.0-beta3] - 2025-03-06
### Beta Release
- Add `restart-policy` to pod, with theses available values : `always`, `never` and `on-failure`. For `pods`, this entry
 is optional, and by default is at null. For job's pods, the default value is `never`

## [4.3.0-beta2] - 2025-03-06
### Beta Release
- Fix issues in Kubernetes Pods Transcriber to not define ports when it is empty

## [4.3.0-beta1] - 2025-03-03
### Beta Release
- PaaS version update to `1.1`
- Fix issues when different pods use same volumes' names
- For persisted volumes, add `name` option to allow pods to share persistent volume
- Always for persisted volumes, add `write-many` to allow concurrent writting (else only concurrent reading is allowed).
    - By Default, only if `write-many` is not set, the value is set to false when pod's replicas it's set to 1, 
      else `write-many`'s default value is at true. 
- Add support of `Job` and cronjob:


    #Job
    jobs:
          <job-name>:
              pods: #mandatory, one or several pods. Keep the same syntax like pods
                  <pod name>: 
                       <pod definition>
              extends: <name> #optional to extends a job from the library
              completions: #optional
                  mode: common or indexed #similar to indexed completion in kubernetes
                  count: 3 #to launch 3 jobs
                  time-limit: 10 #time limit in second to set timeout the job (not a pod, but all pods)
                  success-on: [0, 4] #list of exit int status for a successful job
                  fail-on: [0, 4] #list of exit int status for a failed job
                  limit-on: nameof container to listen
              is-parallel: true #To launch 3*2 pods in parallel or sequential
              planning: during-deployment or scheduled
              schedule: 'crontab syntax' only if planning is set to 'scheduled'


- Support conditions in `*.paas.yaml`. Conditions can be used in anywhere in the file, expected scalar value.
  - The pattern is `if{<VARIABLE_NAME><OPERAND><EXPECTED VALUE>}`
    - With `<VARIABLE_NAME>` is a name of a variable passed to the job at its creation
    - `<OPERAND>` must be one of these :
      - `=`
      - `!=`
      - `<`
      - `>`
      - `<=`
      - `>=`
      - `is empty`
      - `isnot empty`
      - `is null`
      - `isnot null`
    - `<EXPECTED VALUE>` any value, can be wrapped by `"` but is not mandatory
  - If the condition is validated, all nodes under the condition will be merged with the parent node, else nodes will
    be dropped.
  - Nested conditions are allowed
    - Example:


      paas: #Dedicated to compiler
        version: v1
        requires:
          - set1
    
      #Defaults
      defaults:
        storage-provider: foo
    
      if{ENV=prod}:
        paas: #Dedicated to compiler
          version: v1.22
          quotas:
            -   category: compute
                type: cpu
                capacity: 3
                requires: 4
                if{PROVIDER=AWS}:
                  capacity: 2
                  requires: 1

  
## [4.2.6] - 2025-02-07
### Stable Release
- Update dev lib requirements
    - Require Symfony libraries 6.4 or 7.2
    - Update to PHPUnit 12
- Drop support of PHP 8.2
    - The library stay usable with PHP 8.2, without any waranties and tests
    - In the next major release, Support of PHP 8.2 will be dropped

## [4.2.5] - 2025-01-25
### Stable Release
- Update to support Doctrine ODM 2.10 and ODM Bundle 5.1

## [4.2.4] - 2025-01-07
### Stable Release
- Add `isRunnable` to `Project` to know easily if a project is runnable

## [4.2.3] - 2024-12-18
### Stable Release
- Update `AccountType` to set `doctrine_type` as required instead of as an option.

## [4.2.2] - 2024-11-29
### Stable Release
- Complete `YamlParserInterface` with flags value (same than `Symfony`)
- Support to Symfony 7.2

## [4.2.1] - 2024-11-25
### Stable Release
- Fix into `infrastructures/Kubernetes/di.php` to prevent a bug into PHP-DI with PHP8.4.

## [4.2.0] - 2024-11-25
### Stable Release
- Add `enhancements` nod into Yaml configuration to allow third part extensions to add features and availabilities to
  your PaaS. `enhancements` keyword was chosen because `extentions` is too close of `extends` already used.

## [4.1.0] - 2024-11-19
### Stable Release
- Add `requires` section into `paas` section in `*.paas.yaml` file to define some requirements needed to compile the 
  file and run the deployment.
- Add `FeaturesRequirementCompiler` to manage this new section.
- Add contract `Teknoo\East\Paas\Contracts\Compilation\FeaturesRequirement\ValidatorInterface` to define validator to
  check requirements. They can be injected to the `FeaturesRequirementCompiler` by decorating it and use its method
  `addValidator` or by populating the DI entry `teknoo.east.paas.compilation.features_requirement.list`.
- Allow change the `xsd` file used to validate `*.paas.yaml` file by defining the DI entry
  `teknoo.east.paas.compilation.yaml_validation.xsd_file` and `teknoo.east.paas.compilation.yaml_validation.xsd_url`.
- Replace occurence `xml.teknoo.it` to `xml.teknoo.software`.

## [4.0.0] - 2024-11-01
### Stable Release
- Migrate to `Teknoo Recipe` 6.
- Rename `Cookbook` to `Plan`.
    - Old classes and interfaces are removed.
- Migrate to `EditablePlan` all previous `Cookbook` / `Plan`.
    - All `AdditionalStep` behavior are removed, replaced by `EditablePan`
    - `Step` is migrated into `Recipe`

## [3.4.5] - 2024-10-14
### Stable Release
- Update requirement libraries
- Use `random_bytes` instead of `uniqid`

## [3.4.4] - 2024-10-07
### Stable Release
- Update dev lib requirements

## [3.4.3] - 2024-09-13
### Stable Release
- Switch to PHPUnit 11
- Fix coverage
- Update PHPUnit Configuration
- Update devs libraries

## [3.4.2] - 2024-06-18
### Stable Release
- Use ProcessFactoryInterface for Git process like for Image and Project's building tools to avoid clone process

## [3.4.1] - 2024-05-31
### Stable Release
- Fix deprecated : replace `Symfony\Component\HttpKernel\DependencyInjection\Extension`
        by `Symfony\Component\DependencyInjection\Extension\Extension`

## [3.4.0] - 2024-05-23
### Stable Release
- Allow variable usage in some key in the yaml.
    - Warning, the Yaml validation is executed BEFORE variables substitutions. So you can use variables in your
      yaml file only in theses locations :
        - build node (the hook type, not your hook configuration, see the documentation)
        - health check's command
        - map (config map)
        - containers and images variables
- *Minor BC break on provided embedded hooks.* To simplify the creation of Hooks of a same type in different versions,
  like, provide Composer under several version of PHP, the creation in the container of Hooks is not embedded in this
  library and must be implemented into the final project. Usage of Hooks in PaaS stay unchanged, and requires to define
  a collection implementing `HooksCollectionInterface`.
    - Remove DI entries :
        - `teknoo.east.paas.project_building.get_array_from_value`
        - `Teknoo\East\Paas\Infrastructures\ProjectBuilding\ComposerHook:factory`
        - `Teknoo\East\Paas\Infrastructures\ProjectBuilding\ComposerHook`
        - `teknoo.east.paas.composer.timeout`
        - `teknoo.east.paas.composer.path`
        - `Teknoo\East\Paas\Infrastructures\ProjectBuilding\MakeHook:factory`
        - `Teknoo\East\Paas\Infrastructures\ProjectBuilding\MakeHook`
        - `teknoo.east.paas.make.timeout`
        - `teknoo.east.paas.make.path`
        - `Teknoo\East\Paas\Infrastructures\ProjectBuilding\SfConsoleHook:factory`
        - `Teknoo\East\Paas\Infrastructures\ProjectBuilding\SfConsoleHook`
        - `teknoo.east.paas.symfony_console.timeout`
        - `teknoo.east.paas.symfony_console.path`
        - `Teknoo\East\Paas\Infrastructures\ProjectBuilding\NpmHook:factory`
        - `Teknoo\East\Paas\Infrastructures\ProjectBuilding\NpmHook`
        - `teknoo.east.paas.npm.timeout`
        - `teknoo.east.paas.bpm.path`
        - `Teknoo\East\Paas\Infrastructures\ProjectBuilding\PipHook:factory`
        - `Teknoo\East\Paas\Infrastructures\ProjectBuilding\PipHook`
        - `teknoo.east.paas.pip.timeout`
        - `teknoo.east.paas.pip.path`
    - All Hooks requires now as constructor's arguments :
        - the command (a string or an array of string)
        - the timeout
        - the factory to create a `Process` instance, the factory must implement the interface `ProcessFactoryInterface`
          instead of a callable.
          - A default factory is available in the DI under the key `ProcessFactoryInterface`, usable with any provided
            hooks.

## [3.3.7] - 2024-05-14
### Stable Release
- Fix issue with buildable volume, to pass the final mount point as env var instead from variable because it is updated
 when its linked to a pod and each pod can have an individual mount point.

## [3.3.6] - 2024-05-14
### Stable Release
- Fix issue for buildable volume, use the project name instead of the job id, with date as tag
- Fix initContainer to add log

## [3.3.5] - 2024-05-13
### Stable Release
- Fix issue with initContainer without requirements

## [3.3.4] - 2024-05-08
### Stable Release
- Private key is now not mandatory to initialize `Encryption` service, but `decrypt` function is not available

## [3.3.3] - 2024-05-08
### Stable Release
- Fix issue in too long history and limit arbitrary to 150, oldest entries are deleted.

## [3.3.2] - 2024-05-07
### Stable Release
- Add sensitive parameter attribute on methods catching throwable and jobs' data to prevent leak.

## [3.3.1] - 2024-04-29
### Stable Release
- Fix and prevent regression with Cluster in Symfony Serializer 7.0.7 

## [3.3.0] - 2024-04-26
### Stable Release
- Rename `Teknoo\East\Paas\Contracts\Security\EncryptionInterface` supports now base64 encoded for encrypted content.

## [3.2.0] - 2024-04-21
### Stable Release
- Rename `Teknoo\East\Paas\Contracts\Message\MessageInterface` to `Teknoo\East\Paas\Contracts\Security\SensitiveContentInterface`
- Upgrade libs requirements

## [3.1.1] - 2024-04-10
### Stable Release
- Improve `ClusterType` to add constraints to avoid editing of locked cluster with forged requests.

## [3.1.0] - 2024-04-02
### Stable Release
- Add value object `Step` to use with `AdditionalStepsList` to custom `mapping/with` for 
  dynamic steps
- `AdditionalStepsList` use now the class name of the step instead of `AdditionalStepsInterface` when the added step
  is an object.

## [3.0.1] - 2024-03-22
### Stable Release
- Fix support of last PHPStan 1.10.64
- Use State 6.2

## [3.0.0] - 2024-03-18
### Stable Release
- Rework defaults values in job :
  - Defaults values management is migrated into a dedicated compiler `DefaultsCompiler` and no
    longer from the `Conductor`
  - Defaults values are stored into a `DefaultBag` instance, and are no longer passed in dedicated variables
    - `CompilerInterface` (and all implementations) have been updated, following parameters :
      - `?string $storageIdentifier = null`
      - `?string $defaultStorageSize = null`
      - `?string $ociRegistryConfig = null`
      by `DefaultsBag $defaultsBag`
    - `Conductor` inject a new defaultBag in the `CompiledDeploymentInterface` instance and pass it to 
      each compiler. Like Cluster's drivers and Kubernetes Transcribers.
    - Defaults values, from runners's configurations, and from JobUnit's defaults or paas.yaml file are injected
      from the `DefaultsCompiler`. This compiler is the first compiler
    - The `PodCompiler` will use references generated from the `DefaultsBag` instead of scalar value
    - Kubernetes Transcribers get scalar value thanks to the reference via the bag
  - Defaults values can be overidden for a cluster (defined in the project and in the job)
    - RunJob cookbooks, and JobUnit have been updated to pass goods values in the bag to transcriber, defined for 
      the cluster.
    - To override a value for a cluster, you can set it into a new dictionnary, under the cluster'name under 
      `defaults.clusters` in the paas.yaml file. (Like in the documentation).
- To allow configuration of heterogeneous clusters, Job's namespace and hierarchical namespaces are now managed from 
  the cluster's definition and not from the account and the job.
  - Update Account's form type and Cluster form type with the field migration.
  - Remove namespaces information from `Job` and `JobUnit`.
  - Remove namespaces information from `CompiledDeploymentInterface` (and remove `foreachNamespace`).
  - Update Cluster's `DriverInterface` to pass in `configure` method the namespace and the `hnc` behavior.
    - This method is called by a `Cluster` instance.
    - The kubernetes driver pass values to transcriber as parameter of `transcribe`.
  - Remove in `paas.yaml` file information about `namespace` and `use-hierarchical-namespace`.
- Add job variable `JOB_PROJECT_NAME`

## [2.8.2] - 2024-03-13
### Stable Release
- Use Recipe 5+
- some `Promise` with new features

## [2.8.1] - 2024-03-07
### Stable Release
- Fix issue with relative resources requires :
  - % of initial quota capacity and not remaining capacity
- Fix issue when a soft quota is relative to the hard limit

## [2.8.0] - 2024-03-04
### Stable Release
- Add support of quotas into an Account
- Quota are defined for each account, quotas are categorized
  - `compute`, like `cpu` or `gpu`
  - `memory`, like `memory`, `storage`, `huge-page`
- Add `quotas` section under `paas` section in the deployment file (`.paas.yaml`)
- Add `resource` section for each container, with `require` and `limit`
  - `require`: minimum fraction of resources types required to be started
  - `limit`: maximum fraction of resources types for the container. (For a container, not a replicas)
  - If containers have no resources defined (or not fully defined), East PaaS, thanks to its `ResourceManager` will
    share remaining resources to containers.
  - requirements and limits can be relative (a % of the quota's capacity)
- If the sum of requirements exceed the quota, the deployment compilation will be failed and will never be executed.

## [2.7.1] - 2024-02-26
### Stable Release
- Fix typo `preferRealDate` instead of `prefereRealDate`

## [2.7.0] - 2024-02-24
### Stable Release
- Add serializable `defaults` into `Job` and `JobUnit` to allow define defaults values :
  - `storage-provider`
  - `storage-size`
  - `oci-registry-config-name`
  without use extra.
  - `oci-registry-config-name` can be also populate from `XRegistryAuth.auth` value.
- Add original tag to `EmbeddedVolumeImage`.
  - Image created with embedded volume will not include an random part in the name to limit disk usagge
  - The environment name is added to the tag.
- Add the default variable `JOB_ENV_TAG` in Job to be used in your paas.yaml file.
- Use East Common 2.9

## [2.6.0] - 2024-02-21
### Stable Release
- `ClusterCredentialsType` does not show `password` and `token`. And add a non mapped `clear` field to force empty field
  (else the empty value is ignored to avoid to lost data).
- `SshIdentityType` does not show `privateKey`. And add a non mapped `clear` field to force empty field
  (else the empty value is ignored to avoid to lost data).
- `XRegistryAuthType` does not show `password`. And add a non mapped `clear` field to force empty field
  (else the empty value is ignored to avoid to lost data).
- Add `locked` status to cluster to forbid cluster's update when the form's option `allowEditingOfLocked` is not set to
  true. For admin's forms, the attribute is at true.
  - This new attribute has no impact to deployment, only for CRUD operations

## [2.5.3] - 2024-02-16
### Stable Release
- Limit verbose about `extra` in history 

## [2.5.2] - 2024-02-16
### Stable Release
- Fix issue in Job's History sorting : Final must be at the top of the history chain. 

## [2.5.1] - 2024-02-16
### Stable Release
- Factorize pods' transcribers

## [2.5.0] - 2024-02-11
### Stable Release
- Add normalisation feature to project and account to allow manage them through an API
- Add a static method `setExportConfiguration` to `Account`, `ClusterCredentials`, `Job`, `Project`, `SshIdentity` and
  `XRegistryAuth` to change at runtime groupe's normalisation

## [2.4.9] - 2024-02-06
### Stable Release
- Fix compliance issue with `ClassFinderDenormlizer` and Symfony 7

## [2.4.8] - 2024-02-06
### Stable Release
- Require `Recipe` 4.6+
- Require `East Foundatin` 7.5.2+ 
- `AddHistory`, `RunJob` cookbooks require a `MessageInterface` ingredient
- `NewJob` cookbook require `projectId` and `envName` ingredient
- Replace `Recipe's ChefInterface` reference to `East Foundation's ManagerInterface`
- Add documentation about cookbooks and East PaaS architecture.

## [2.4.7] - 2024-01-31
### Stable Release
- Require East Common 2.7
- Require East Foundation 7.5.1
- Common `DatesService` is deprecated, use Foundation's `DatesService` instead

## [2.4.6] - 2024-01-16
### Stable Release
- Support Doctrine Mongo ODM Bundle 5+

## [2.4.5] - 2023-12-04
### Stable Release
- Support Symfony 7+

## [2.4.4] - 2023-12-01
### Stable Release
- Update dev lib requirements
- Support Symfony 6.4+ (7+ comming soon)

## [2.4.3] - 2023-11-30
### Stable Release
- Update dev lib requirements
- Support Symfony 6.4+ (7+ comming soon)

## [2.4.2] - 2023-11-29
### Stable Release
- Support hosts aliases on ingress

## [2.4.1] - 2023-11-24
### Stable Release
- Support of Doctrine ODM 2.6.1+

## [2.4.0] - 2023-11-12
### Stable Release
- Update to East Common 2.5
  - Add `teknoo.east.paas.rendering.clean_html` and `teknoo.east.paas.admin.rendering.clean_html`

## [2.3.0] - 2023-11-12
### Stable Release
- Add hook about Symfony Console to run some command in a Symfony project.
  - DI parameters are :
    - to custom bin path : `teknoo.east.paas.symfony_console.path` 
    - to custom timeout :  `teknoo.east.paas.symfony_console.timeout`

## [2.3.0-beta1] - 2023-11-12
### Stable Release
- Add hook about Symfony Console to run some command in a Symfony project.
  - DI parameters are :
    - to custom bin path : `teknoo.east.paas.symfony_console.path` 
    - to custom timeout :  `teknoo.east.paas.symfony_console.timeout`

## [2.2.9] - 2023-11-09
### Stable Release
- Use lasts Teknoo libraries to fix some bugs

## [2.2.8] - 2023-10-06
### Stable Release
- Fix issues with `PHPUnit 10.4+`

## [2.2.7] - 2023-10-01
### Stable Release
- Remove virtualenv management in Pip Hook. It must be directly managed by the bin or script passed as pip path.

## [2.2.6] - 2023-10-01
### Stable Release
- Fix wrong path replaced for `${PWD}` in hooks.

## [2.2.5] - 2023-09-28
### Stable Release
- For theses Following hooks path, the environment variable `${PWD}` can be used.
  - `teknoo.east.paas.composer.path`
  - `teknoo.east.paas.make.path`
  - `teknoo.east.paas.npm.path`
  - `teknoo.east.paas.pip.timeout`
  - `teknoo.east.paas.pip.path`
  Warning : To keep actual behavior (command as array of arguments), the "variable" `${PWD}` will be
  directly replaced before passed to Symfony Process by the hook class. The substitution is 
  not performed by the shell.

## [2.2.4] - 2023-09-20
### Stable Release
- Following hooks configurations entries accept now array, ArrayObject instance and string:
  - `teknoo.east.paas.composer.path`
  - `teknoo.east.paas.make.path`
  - `teknoo.east.paas.npm.path`
  - `teknoo.east.paas.pip.timeout`
  - `teknoo.east.paas.pip.path`

## [2.2.3] - 2023-09-16
### Stable Release
- Following hooks configurations entries accept also array of string instead of string:
  - `teknoo.east.paas.composer.path`
  - `teknoo.east.paas.make.path`
  - `teknoo.east.paas.npm.path`
  - `teknoo.east.paas.pip.timeout`
  - `teknoo.east.paas.pip.path`

## [2.2.2] - 2023-09-16
### Stable Release
- QA

## [2.2.1] - 2023-09-15
### Stable Release
- Complete errors descriptions during decryption message

## [2.2.0] - 2023-09-13
### Stable Release
- Add encryptions capacities in messages between servers and agents or workers
  - Define env var `TEKNOO_PAAS_SECURITY_ALGORITHM` (with `rsa` ou `dsa`).
  - Define env var `TEKNOO_PAAS_SECURITY_PRIVATE_KEY` to define the private key location in the filesystem (to decrypt).
  - Define env var (optional) `TEKNOO_PAAS_SECURITY_PRIVATE_KEY_PASSPHRASE` about the passphrase to unlock the 
    private key.
  - Define env var `TEKNOO_PAAS_SECURITY_PUBLIC_KEY` to define the public key location in the filesystem (to encrypt).
- Add #[SensitiveParameter] to prevent leak.

## [2.2.0-beta3] - 2023-09-13
### Beta Release
- Complete test

## [2.2.0-beta2] - 2023-09-08
### Beta Release
- Fix MessageInterface Segregation
- Fix FeatureContext

## [2.2.0-beta1] - 2023-09-08
### Beta Release
- Add encryption capacities in messages between servers and agents or workers
- Add #[SensitiveParameter] to prevent leak.

## [2.1.1] - 2023-08-13
### Stable Release
- Fix wrong error template path in routes
- ODM : Jobs use now DBRef of Cluster and not embedded cluster (to avoid bug with Doctrine ODM)
- ODM : fix cascades operations of jobs
- Add digest group on job export

## [2.1.0] - 2023-08-10
### Stable Release
- Require East Foundation 7.3+.
- Add normalizations groupes "api" to exclude all credentials, certificates and keys of jobs.

## [2.0.4] - 2023-08-06
### Stable Release
- Reorder options in Symfony Routes

## [2.0.3] - 2023-07-19
### Stable Release
- Add meta key to ingress to allow custom configuration, like letsencrypts

## [2.0.2] - 2023-07-17
### Stable Release
- Support Python Virtualenv

## [2.0.1] - 2023-07-14
### Stable Release
- Support PHP-DI Compilation

## [2.0.0] - 2023-07-13
### Stable Release
- Support PHP-DI 7.0+
- Support Laminas Diactoros 3.0+
- Fix decprecations in Symfony Normalizer and Denormalizers

## [2.0.0-beta1] - 2023-07-12
### Beta Release
- Support PHP-DI 7.0+
- Support Laminas Diactoros 3.0+

## [1.8.2] - 2023-07-12
### Stable Release
- Fix hooks for  PIP

## [1.8.1] - 2023-07-06
### Stable Release
- Fix hooks for  PIP and NPM

## [1.8.0] - 2023-06-13
### Stable Release
- Convert Composer namespace to ProjectBuild to host any dependencies managers
- Initial support of npm, pip and make tools
- DI key `teknoo.east.paas.composer.phar.path` replaced by `teknoo.east.paas.composer.path`.
  - `teknoo.east.paas.composer.phar.path` is deprecated.

## [1.7.1] - 2023-06-07
### Stable Release
- Update Teknoo libs
- Require Symfony 6.3 or newer

## [1.7.0] - 2023-05-22
### Stable Release
- Add `stateless` property to pod, set atomaticaly to true if a pod use a persistent storage, by default a pod is 
  stateless.
- Support StatefulSet and use it instead of Deployment for all stateful pod.
- Add DI key `teknoo.east.paas.kubernetes.statefulSets.require_label` dedicated for statefulsets, like 
 `teknoo.east.paas.kubernetes.deployment.require_label` used for deployment, to prefix all labels requirement.

## [1.6.1] - 2023-05-15
### Stable Release
- Update dev lib requirements
- Update copyrights

## [1.6.0] - 2023-04-16
### Stable Release
- Rename `teknoo.east.paas.worker.global_variables` to `teknoo.east.paas.compilation.global_variables`
- Rename `teknoo.east.paas.conductor.images_library` to `teknoo.east.paas.compilation.containers_images_library`
- Rename `teknoo.east.paas.pods.library` to `teknoo.east.paas.compilation.pods_extends.library`
- Rename `teknoo.east.paas.containers.library` to `teknoo.east.paas.compilation.containers_extends.library`
- Rename `teknoo.east.paas.services.library` to `teknoo.east.paas.compilation.services_extends.library`
- Rename `teknoo.east.paas.ingresses.library` to `teknoo.east.paas.compilation.ingresses_extends.library`
- These keys also accept iterators and are no longer mandatory.
- Update dev lib requirements
- Support PHPUnit 10.1+
- Migrate phpunit.xml

## [1.5.4] - 2023-04-11
### Stable Release
- Allow psr/http-message 2

## [1.5.3] - 2023-03-22
### Stable Release
- Support Kubernetes client's timeout
- Add DI key `teknoo.east.paas.kubernetes.timeout` to allow custom it. Default to no timeout.

## [1.5.2] - 2023-03-21
### Stable Release
- Use East Common 1.9
- Fix TeknooEastWebsite to TeknooEastPaas namespace in twig definitions and routes

## [1.5.1] - 2023-03-13
### Stable Release
- Q/A

## [1.5.0] - 2023-02-16
### Stable Release
- Support CA Certificate for Kubernetes Client

## [1.4.1] - 2023-02-12
### Stable Release
- Remove phpcpd and upgrade phpunit.xml

## [1.4.0] - 2023-02-09
### Stable Release
- Use Teknoo Kubernetes Client 1.1
- Support Kubernetes authentication with certificate
- Remove default implementation of `teknoo.east.paas.kubernetes.http.client`, use Kubernetes Client behavior instead
- Remove option `teknoo.east.paas.symfony.http.client.ssl.verify` use `teknoo.east.paas.kubernetes.ssl.verify` instead.
  (The option come back).
- Add Client key in Cluster credential 

## [1.3.1] - 2023-02-03
### Stable Release
- Update dev libs to support PHPUnit 10 and remove unused phploc

## [1.3.0] - 2023-01-30
### Stable Release
- Add `Require` option on pod to place them on nodes with the necessary capacities (`NodeSelector` or `nodeAffinity` 
  behavior).
- Add `extends` options on `container`, `pod`, `service` and `ingress` to allow adminisrators to provide defaults 
  configurations.

## [1.2.0] - 2023-01-24
### Stable Release
- Add Ping step, using Foundation Ping service, to allow dev to implement pings actions
- Add SetTimeLimit and UnsetTimeLimit services to kill to long operations. 
   By default, the limit is fixed to 5minutes and can be overrided by defining 
   the key `teknoo.east.paas.worker.time_limit` (in seconds)

## [1.1.0] - 2023-01-20
### Stable Release
- Add `UpgradeStrategy` in pod definition : `upgrade.strategy: "recreate" or "rolling-upgrade"`
  - To kill old pod before or after the upgrade 
    - `rolling-upgrade` to kill after the pod, when it is healthy
    - `recreate` to kill before when a resource can not be shared by two pod
    - `rolling-upgrade` is default behavior
- Add `FsGroup` in pod definition to implement the FsGroup behavior in Kubernetes :  
  - all processes of the container are also part of the supplementary group ID with `FsGroup` value. 
  - The owner of mounted volumes and any files created in that volume will be Group ID with `FsGroup` value.

## [1.0.0] - 2023-01-11
### Stable Release
- First stable release

## [0.0.136] - 2023-01-08
### Dev Release
- Teknoo Kubernetes Client 0.31
- Fix Kubernetes Factory

## [0.0.135] - 2023-01-04
### Dev Release
- Migrate to Teknoo Kubernetes Client

## [0.0.134] - 2022-12-19
### Dev Release
- Support liveness probe and healtcheck features

## [0.0.133] - 2022-12-16
### Dev Release
- QA Fixes

## [0.0.132] - 2022-12-11
### Dev Release
- Fix .paas.yml validation

## [0.0.131] - 2022-12-10
### Dev Release
- Add regex to paas xsd validation to support identifier with only alphanumeric characters and the `-`
- Replace ReplicaSet by Deployment
- Kubernetes : Use apply instead of create/update
- RollingUpgrade strategy : can define max unavailable and upgrading pods in same time

## [0.0.130] - 2022-12-06
### Dev Release
- Remove deprecated from Symfony 6.2
- Support only Symfony 6.2 or later

## [0.0.129] - 2022-12-04
### Dev Release
- Fix behavior with hierarchical namespaces
- Fix behat tests
- Add prefix into project for all elements (maps, secrets, pods, services, ingress, and persistant volumes)
  during deployment. References in the `paas.yml` must be without this prefix. This prefix is automatically passed to
  new job created and job unit json export.
- Add substitution `R{XXXX}` in addition of `${XXX}` to prefix (when it's defined, else the value is
  directly used) the name passed into a container (like the service name of the database).

## [0.0.128] - 2022-12-01
### Dev Release
- Prevent secret leaks in transcribers' returns

## [0.0.127] - 2022-12-01
### Dev Release
- Fix processes' timeouts as float
- image builder use processes' timeouts behavior instaed of set_time_limit

## [0.0.126] - 2022-11-30
### Dev Release
- Fix histories' serials numbers persistence in db
- add optional entry in di `teknoo.east.paas.composer.timeout` and
  `teknoo.east.paas.git.cloning.timeout` to set timeout on composer and
  git subprocess.

## [0.0.125] - 2022-11-30
### Dev Release
- Debug compiled deployment to not create buildable image for external image
- Remove "-service" to service on kubernetes to can more easily call them in a container
- Improve writable data in image builder
- Add writable option into embedded volume in container to allow write some stuff into container FS
- Add option into ingress to set backend accept only https
- Fix bug in building image to not copy last folder when the path is a directory in dest
- DeserializeJob get global variables only from key `teknoo.east.paas.worker.global_variables` in DI, and never from $_ENV
- Config map are not base64 encoded
- Fix service are by default internal if the key is not defined
- fix service definition in paas.yaml to not require pod entry

## [0.0.124] - 2022-11-27
### Dev Release
- All containers in a pod are directly mapped to localhost as host alias in each container of the pod.

## [0.0.123] - 2022-11-26
### Dev Release
- Composer hook can accept `action` and `arguments` keys as option instead of directly `action` value to pass some
  arguments to composer
- Improve checks about command passed to `composer`

## [0.0.122] - 2022-11-25
### Dev Release
- Update symfony configuration for behat
- Histories have also a serial number used to sort them if it is greater than 0.
- Serial generator is added to Teknoo/East/PaaS/Job/History namespace to redefine serial number generation.
- Git clone support of https/http
- Ignore host key fingerprint for ssh clone (prefere https access)

## [0.0.121] - 2022-11-09
### Dev Release
- Migrate behat's context in tests directory
- Complete test and check paas compilation
- Fix some bug in job deserializing and pod compilation

## [0.0.120] - 2022-11-07
### Dev Release
- Replace BuildKit by an oci image builder, not require docker daemon

## [0.0.119] - 2022-11-06
### Dev Release
- Add Map (inspired by ConfigMap in Kubernetes) to create collection of keys-values, able to store configurations and
  parameters for pods
- Secret and Map can be fully imported by using the key `import-secrets` instead `from-secrets` and
 `import-maps` instead `from-maps` in pods's variables configuration

## [0.0.118] - 2022-11-05
### Dev Release
- Replace `ReplicationController` by `ReplicaSet` in Kubernetes

## [0.0.117] - 2022-10-24
### Dev Release
- Add secret's type
- fix wording

## [0.0.116] - 2022-10-23
### Dev Release
- Add `writeSpec` as protected method in all transcribers to allow developers to custom specs in theirs implementations.
- All transcribers can be in the DI by rewriting the entry `<NameOfOriginalTranscriber>:class`.

## [0.0.115] - 2022-10-19
### Dev Release
- Add JobUnit Short Id to limit length of image's name

## [0.0.114] - 2022-10-17
### Dev Release
- Debug init container for prepopulated volume
- Fix repication controller transcriber to run a new deployment instead of update
  (will be improved later with a scale down before delete old RC)

## [0.0.113] - 2022-10-15
### Dev Release
- Support Recipe 4.2+

## [0.0.112] - 2022-10-10
### Dev Release
- Fix `teknoo.east.paas.kubernetes.default*` to `teknoo.east.paas.kubernetes.ingress.default*`

## [0.0.111] - 2022-10-10
### Dev Release
- Fix `IngressTranscriber` to use `ServiceTranscriber` suffix on service name

## [0.0.110] - 2022-10-09
### Dev Release
- `JobUnit::updateDefaults` will not add an empty `oci-registry-config-name` when they is an empty value.

## [0.0.109] - 2022-10-09
### Dev Release
- `Job::setExtra` will not erase previous extra.

## [0.0.108] - 2022-10-02
### Dev Release
- Add `teknoo.east.paas.kubernetes.default_annotations` to add specific annotations to ingress
- Fix ingress default class

## [0.0.107] - 2022-09-18
### Dev Release
- Migrate `VisitableInterface` to East Common

## [0.0.106] - 2022-09-18
### Dev Release
- Rename `FormMappingInterface` to `VisitableInterface`, and accept any callable instead of `FormInterface`.
- Remove `FormInterface`.

## [0.0.105] - 2022-09-16
### Dev Release
- Fix Git CloningAgent to use the ssh identity user name, and support git repository address with a `git@`.

## [0.0.104] - 2022-09-14
### Dev Release
- Reword `$defaultOciRegistryConfig` to `$$ociRegistryConfig`

## [0.0.103] - 2022-08-27
### Dev Release
- Support East Common 1.4.1

## [0.0.102] - 2022-08-20
### Dev Release
- Add new entry in paas configuration :
  * `.defaults.storage-provider`
  * `.defaults.storage-size`
  * `.defaults.oci-registry-config-name`
  To allow developer to define defaults values when they are not defined into pods or volumes.
- Add `IdentityWithConfigNameInterface` to create identity object with a config name to reference it into anothers
  resources, like for oci registries.

## [0.0.101] - 2022-08-20
### Dev Release
- Fix kubernetes resource name
- Create persistents volumes in kubernetes before use it into pods
- Persistent volume can be reseted (deleted and recreated) at each deployment by setting the option 
 `reset-on-deployment` at true in the paas yaml file
- Improve Buildkit output catching
- Fixing issue of pod with a private OCI registry / docker hub, and secret passed into `imagePullSecrets`
- Allow developpers to custom the secret name to use into pod by adding the option `oci-registry-config-name` in pod
  definition in the paas yaml file.
- Allow vendors to define a default `oci-registry-config-name` value thanks to DI parameter
 `teknoo.east.paas.default_oci_registry_config_name`

## [0.0.100] - 2022-08-17
### Dev Release
- Add support of storage-size for persistent volume
- Persistent volume are converted as PVC into kubernetes
- Add Volume Transcriber for Kubernetes
- Fix bad behavior with namespace transcriber, it must not create namespace when hierarchical NS are not supported

## [0.0.99] - 2022-08-15
### Dev Release
- Add `Account::$prefixNamespace` property to help to manage shared clusters

## [0.0.98] - 2022-08-14
### Dev Release
- Support last version of `Teknoo East Common`
- Update writers to support `preferRealDateOnUpdate` behavior

## [0.0.97] - 2022-08-06
### Dev Release
- Fix composer.job

## [0.0.96] - 2022-08-01
### Dev Release
- Add `GenericTranscriberInterface` for Kubernetes transcriber to always run
- Fix job list, sort by last updated as first
- By default, the PrepareJob test claim an updated date instance
- Add 'teknoo.east.paas.symfony.prepare-job.prefer-real-date' to allow to disable this behavior

## [0.0.95] - 2022-07-26
### Dev Release
- Add `CompiledDeploymentInterface::forNamespace` to perform some operation with the deployment`s namespace
- Add transcriber to create namespace before other kubernetes transcriber
- Fix some bug on secret transcriber and namespace management
- fix service transcriber

## [0.0.94] - 2022-07-17
### Dev Release
- Fix Cascade in mapping

## [0.0.93] - 2022-07-16
### Dev Release
- Fix Cascade in mapping
 
## [0.0.92] - 2022-07-15
### Dev Release
- Fix Cascade in mapping

## [0.0.91] - 2022-07-10
### Dev Release
- Add `AccountAwareInterface` to extract account's data for external operations

## [0.0.90] - 2022-06-19
### Dev Release
- Fix SaveJob error handler

## [0.0.89] - 2022-06-18
### Dev Release
- Define exception code

## [0.0.88] - 2022-06-17
### Dev Release
- Clean code and test thanks to Rector
- Update libs requirements

## [0.0.87] - 2022-06-06
### Dev Release
- `History::clone` is able to sort new history in correct time order to avoid a later update erase the final update

## [0.0.86] - 2022-06-06
### Dev Release
- Remove Simplify/git-wrapper
- Switch to Symfony Process + direct call git CLI tools (To manage easily ssh keys per project via env vars, 
  without additional tools, gitlib is not usable with dynamic privates keys)
- Update `Infrastructure\Git\CloningAgent` and `Infrastructure\Git\Hook` with `Symfony Process`
- Rename `DispatchJob` message to `MessageJob`

## [0.0.85] - 2022-05-28
### Dev Release
- Improve errors handling in Recipe's steps.

## [0.0.84] - 2022-04-25
### Dev Release
- Configuration file in project repository is not mandatory `.paas.yaml` and msut be
  defined in the DI under the key `teknoo.east.paas.project_configuration_filename`.

## [0.0.83] - 2022-04-21
### Dev Release
- Cookbooks `NewAcccountEndPoint`, `NewProjectEndPoint` and `AbstractEditObjectEndPoint` accepts a new argument in constructorm called `defaultErrorTemplate` to set in the
  initial workplan the `errorTemplate` ingredient to avoid to set for each use.
- This variable can be set in the DI via the special key `teknoo.east.common.cookbook.default_error_template`
- `AbstractEditObjectEndPoint` accepts `$loadObjectWiths` in constructor to define mapping for `LoadObject` step.
- `NewAcccountEndPoint` accepts `$createObjectWiths` in constructor to define mapping for `CreateObject` step.
- `NewProjectEndPoint` accepts `$createObjectWiths` in constructor to define mapping for `CreateObject` step.

## [0.0.82] - 2022-04-19
### Dev Release
- Fix `NewProjectEndPoint` to implement the good interface
- Require `East Common` `1.0.4`
- Accounts and projects endpoints does not require slugs

## [0.0.81] - 2022-04-17
### Dev Release
- Rename `.yml` files to `.yaml`
- Add Account::namespaceIsItDefined

## [0.0.80] - 2022-04-10
### Dev Release
- Fix `routing_admin_account.yml`
- Fix `routing_admin_job.yml`
- Fix `routing_admin_project.yml`

## [0.0.79] - 2022-04-08
### Dev Release
- Fix return type in `JobUnitDenormalizer`
- Fix `routing_admin_account.yml`

## [0.0.78] - 2022-04-08
### Dev Release
- Switch from `East Website` to `East Common`

## [0.0.77] - 2022-03-18
### Dev Release
- Remove `teknoo.east.paas.kubernetes.ssl.verify` and replace by `teknoo.east.paas.symfony.http.client`
- Kubernetes HTTP Client can be injected via the DI key `teknoo.east.paas.symfony.http.client`, else
  HttpPlug will be automatically detect and load the first client found
- `teknoo.east.paas.kubernetes.http.client` is by default created in the DI definitions provided with Symfony integration
  if `HttplugClient` is available.

## [0.0.76] - 2022-03-13
### Dev Release
- Rollback on some imutable object, readonly is not compliant with doctrine dbal/mongodb

## [0.0.75] - 2022-03-11
### Dev Release
- Require Recipe 4.1.2+ or later
- Improve PHPStan analyse

## [0.0.74] - 2022-03-08
### Dev Release
- Support States 6.0.1+
- Support Recipe 4.1.1+
- Support East Foundation 6.0.2+
- Support East Website 7.0.2+
- Remove support of `PHP 8.0`, support only `PHP 8.1+`
- Remove support of `Symfony 5.4`, support only `Symfony 6.0+`
- Public constant are finals
- File's Visibility are Enums
- Service's protocol Enums
- Use readonly properties behaviors on Immutables
- Use `(...)` notation instead array notation for callable
- Enable fiber support in api endpoint

## [0.0.73] - 2022-02-28
### Dev Release
- Support East Foundation 6.0
- Support Recipe 4.0.1

## [0.0.72] - 2022-02-11
### Dev Release
- Support Immutable 3.0
- Support State 6.0
- Support Recipe 4.0

## [0.0.71] - 2021-12-19
### Dev Release
- Fix some deprecation with PHP 8.1

## [0.0.70] - 2021-12-12
### Dev Release
- Remove unused QA tool
- Remove support of Symfony 5.3
- Support Symfony 5.4 and 6.0+
- 
## [0.0.69] - 2021-11-21
### Dev Release
- Switch to PHPStan 1.1+
- Fix some QA

## [0.0.68] - 2021-10-01
### Dev Release
- Add `verifyAccessToUser` to `Account` to check user's rights about a project

## [0.0.67] - 2021-09-13
### Dev Release
- Migrate to last Teknoo libs, Recipe 3.3 and Website 6.0
- Fixing Contracts namespaces about compilation
- QA, Fix PHPDoc

## [0.0.66] - 2021-08-15
### Dev Release
- Improve promise uses

## [0.0.65] - 2021-08-12
### Dev Release
- Switch to `Recipe Promise`
- Remove support of Symfony 5.2

## [0.0.64] - 2021-07-24
### Dev Release
- Fix ReplicationController names in Kubernetes

## [0.0.63] - 2021-07-21
### Dev Release
- Migrate to FlySystem 2.2+

## [0.0.62] - 2021-07-20
### Dev Release
- Improve errors messages, to keep all errors messages.

## [0.0.61] - 2021-07-19
### Dev Release
- History event use by defaut real date instead of first fetched date value

## [0.0.60] - 2021-07-18
### Dev Release
- Fix errors management when job running

## [0.0.59] - 2021-07-12
### Dev Release
- Update documents and dev libs requirements.
- Complete tests.  
- Rename Namespace `Conductor` to `Compilation`.
- Rename Namespace `Conductor\Compilation` to `Compilation\Compiler`.
- Rename Namespace `Compilation` to `Compilation\CompiledDeployment`.

## [0.0.58] - 2021-07-05
### Dev Release
- Update libs requirement

## [0.0.57] - 2021-06-20
### Dev Release
- Update to East Foundation 5.3.1 and Website 5.1.1
- Rework error notifications by adding new ErrorResponse, compliant with PSR and East response to pass to the client
- Add History and Job responses, compliant also with PSR and East for client to be use in any context.

## [0.0.56] - 2021-06-20
### Dev Release
- Update to Recipe 3.1, East Foundation 5.2 and Website 5.1

## [0.0.55] - 2021-06-13
### Dev Release
- Remove Symfony routes about worker and api (use Messenger instead). Endpoints stay available, routes can be implemented
  manually.

## [0.0.54] - 2021-06-13
### Dev Release
- Rework symfony's routing files to allow dev to override easily a some definitions

## [0.0.53] - 2021-05-31
### Dev Release
- Minor version about libs requirements

## [0.0.52] - 2021-04-28
### Dev Release
- Some optimisations on array functions to limit O(n)

## [0.0.51] - 2021-04-11
### Dev Release
- Update to last Doctrine Common and remove deprecation
- Switch to Simplify GitWrapper

## [0.0.50] - 2021-04-01
### Dev Release
- Job can have extra value,
- JobUnit can have extra value, and can be fetched thanks to `runWithExtra`
- JobUnit inject to Manager extras values to be reinjected into history into DeserializedJob step

## [0.0.49] - 2021-03-30
### Dev Release
- Fix DI about RunJobCommand
- Require East Foundation 5.0.2+

## [0.0.48] - 2021-03-28
### Dev Release
- Migrate to last Website version and switch to `Teknoo\East\Website\Contracts\ObjectInterface`

## [0.0.48] - 2021-03-28
### Dev Release
- Migrate to last Website version and switch to `Teknoo\East\Website\Contracts\ObjectInterface`

## [0.0.47] - 2021-03-25
### Dev Release
- Fix Project's account

## [0.0.46] - 2021-03-24
### Dev Release
- Constructor Property Promotion
- Non-capturing catches

## [0.0.45] - 2021-03-21
### Dev Release
- Migrate toPHP*
- Remove support of Symfony 4.4
- QA
- Fix license header

## [0.0.44] - 2021-03-17
### Dev Release
- Migrate ResponseInterface type hitting to MessageInterface, complete message object to pass job's ids
- Remove JobUnit prepare URL
- Migrate SendHistory/PushResult to Messenger, and 
- Migrate PSR18 SendHistory/PushResult to Messenger
- Clean Main DI, remove resolvers
- Add Handler for Messenger to send a HTTP message via a PSR 18 Driver (not enable by default)
- Add Handler for Messenger to dedicated to Symfony Console, replace Console dedicated steps
- Add Handler forwarder to enable this previous handlers only on console context.

## [0.0.43] - 2021-03-09
### Dev Release
- Clean symfony yaml indentations

## [0.0.42] - 2021-03-09
### Dev release
- Rename `Teknoo\East\Paas\Infrastructures\Symfony\Messenger\Sensitive\DispatchJob` to `DispatchJob`

## [0.0.41] - 2021-03-08
### Dev release
- Remove also Guzzle component

## [0.0.40] - 2021-03-08
### Dev release
- Remove `GuzzleTransport` and `TransportFactory` for Symfony Messenger, must be implemented into the final project
  and not provided here.

## [0.0.39] - 2021-03-07
### Dev release
- Fix deprecated in Doctrine ODM Mapping
- Account Type can set namespace to readonly
  
## [0.0.38] - 2021-03-06
### Dev release
- Replace `*AdditionalStepsInterface` entries to return an instance of the required interface instead of generic
 `AdditionalStepsInterface`.

## [0.0.37] - 2021-03-05
### Dev release
- Add Cookbook interface `EditAccountEndPointInterface` and `EditProjectEndPointInterface`
- Add abstract cookbook from EditContent Cookbook to implement previous interfaces `AbstractEditObjectEndPoint`   
- Add Symfony service `teknoo.east.paas.endpoint.admin.edit.account`
- Add Symfony service `teknoo.east.paas.endpoint.admin.edit.project`
- Switch admin routes to use these new cookbook  
- Replace `AdditionalStepsInterface:*` entries in DI by dedicated interfaces

## [0.0.36] - 2021-03-02
### Dev release
- Add Cluster::tellMeYourEnvironment to fetch cluster's env
- Add Project::listMeYourEnvironments to fetch all envs of a project

## [0.0.35] - 2021-03-02
### Dev release
- Add ObjectAccessControlInterface to NewProjectEndpoint

## [0.0.34] - 2021-02-27
### Dev release
- Update libs

## [0.0.33] - 2021-02-25
### Dev release
- Switch to East Foundation 4.0

## [0.0.32] - 2021-02-24
### Dev release
- Replace ServerRequestInterface requirement by MessageInterface requirement

## [0.0.31] - 2021-02-19
### Dev release
- Rename ImagesRepository to ImagesRegistry

## [0.0.30] - 2021-02-17
### Dev release
- Storage identifier (PVC name) can be passed in RunJob recipe.
- Recipes RunJob, NewJob and AddHistory can be completed thanks to `AdditionalStepsInterface`

## [0.0.29] - 2021-02-10
### Dev release
- Fixing NewProjectEndPoint cookbook
- Fix coobooks priorities
- Require East Website 4.1.7+

## [0.0.28] - 2021-02-09
### Dev release
- Update AdditionalStepsList to accept also BowlInterface instances

## [0.0.27] - 2021-02-09
### Dev release
- Add NewProjectEndPointInterface and NewProjectEndPoint to allow custom project creation
- AdditionalStepsList need priority for each step added and, they will be iterated on its order
- Trait to manage AdditionalStepsList for NewAccountEndPoint and NewProjectEndPoint
- Create `@teknoo.east.paas.endpoint.admin.new.project` and update project create route

## [0.0.26] - 2021-02-08
### Dev release
- Update ClusterCredentials to support only HTTP auth or Bearer auth.
  
## [0.0.25] - 2021-02-07
### Dev release
- Kubernetes client factory supports injection of Maclof repositories registry during
  client creation

## [0.0.24] - 2021-02-07
### Dev release
- Extract Kubernetes Driver factory to independent class from DI

## [0.0.23] - 2021-02-06
### Dev release
- Update to last Teknoo libraries, including Website 4.1.4
- Replace Account's property `owner` to `users` to allow several users on account

## [0.0.22] - 2021-02-04
### Dev release
- Update to last Teknoo libraries, including Website 4.1
- Fix deprecated in Symfony DI

## [0.0.21] - 2021-01-27
### Dev release
- Add namespace support, managed by account, included into the compiled deployment and pass to Kubernetes
- Add Yaml file validation, thanks to a XSD schema and an internal convertissor Yaml to XML
- Add type of cluster (`Kubernetes`, `Docker Swarm`, etc...) in project, and a Directory object to manage a set of 
  `Teknoo\East\Paas\Contracts\Cluster\ClientInterface` to manage several types of cluster in a same installation, 
  with a same PaaS, able to read a compiled deployment object to perform deployment and exposing.
- Update compilation to support the validation, the goot client selection and namespace   
- Update to Teknoo/States 4.1.7, Teknoo/Recipe 2.3, Teknoo/East Foundation 3.3 and Teknoo/Website 4.0 and implement
  new system of HTTP endpoints and controllers provided by Website to allow customisations in Project PaaS Implementation
- Update Symfony Routing, and migrate all common steps of Endpoint's recipe to Common namespace in Src  
- Custom the endpoint dedicated to New Account to allow custom step, to inject in the recipe thanks to the DI's entry 
  `AdditionalStepsInterface` to perform some custom operations, like create account on kubernetes, or registry.
- Split huge Conductor/Compilator (To tranform the file `.paas.yml` to a set a independent compiler, called by an 
  agnostic Conductor). Compiler implement an interface and compilers can be added or replace in the conductor via the DI
  to allow add resources or services in your PaaS platform.
- Transform and normalize the CompiledDeployment to an interface, to allow you implement your own CompiledDeployment 
  object to resume `.paas.yml` to execute them
- Rework the Kubernetes client to transform transcriber as independents classes, called by the client, allowing you to
  custom, change or add transcriber to the client.

## [0.0.20] - 2021-01-01
### Dev release
- Change definitions of volume in Pod
- Manage external image from image registry
- Rename DockerRepository to ImageRegistry
- Pod's containers can use embedded volumes to build a new image with files from the git repository without use
  and external volume to mount in Kubernetes.
- Add nez type of Image called EmbedddedVolumeImage and interfaces BuildableInterface and RegistrableInterface
- Change Docker to Image
- Image building with Image use only pipes and environments variables without write temp files
- Persistent volume

## [0.0.19] - 2020-12-06
### Dev release
- Display result and history in CLI when RunJob recipe is launch in CLI.

## [0.0.18] - 2020-12-03
### Dev release
- Official Support of PHP8

## [0.0.17] - 2020-11-11
### Dev release
- Remove composer bin in Composer hook and replace by `teknoo.east.paas.composer.phar.path` parameter

## [0.0.16] - 2020-11-11
### Dev release
- Add Symfony command to run a job (thanks to cookbook) without start a PaaS server.

## [0.0.16-beta1] - 2020-11-07
### Dev release
- Create Symfony command to run a job (thanks to cookbook) without start a PaaS server.

## [0.0.15] - 2020-10-30
### Dev release
- Increase coverage
- Improve DI
- Implements Problem+json rfc7807
- Update composer

## [0.0.14] - 2020-10-25
### Dev release
- Fix mistake in ClusterCredentialsType

## [0.0.13] - 2020-10-25
### Dev release
- Require Teknoo/States ^4.1.3
- Remove useless code : BillingInformation, PaymentInformation, DockerRepository's name

## [0.0.12] - 2020-10-23
### Dev Release
- QA

## [0.0.11] - 2020-10-22
### Dev Release
- Fix lastest typo to latest
- Ignore error on rm of previous buildx builder in template

## [0.0.10] - 2020-10-22
### Dev Release
- Fix Docker plugin DI
- Use Alpine as base image instead debian

## [0.0.9] - 2020-10-22
### Dev Release
- Migrate to East Foundation ^3.2.2
- Migrating to Docker buildx
- Add Cluster credentials user/password
- Remove name in ClusterCredentials
 
## [0.0.8] - 2020-10-13
### Dev Release
- Migrate to Recipe 2.1
- Migrate to Recipe Cookbook instead of dynamic recipe in DI
- Migrate to East Foundation 3.2

## [0.0.7] - 2020-09-18
### Dev Release
- Update QA and CI tools
- Fix tests issues on poor performance worker
- Fix for minimum requirements 
- Fix issues with SF4.4

## [0.0.6] - 2020-09-16
### Dev release
- Require teknoo/states 4.1+
- Add new Hook to clone a git repository without use git submodule

## [0.0.5] - 2020-09-10
### Dev release
- Use new version of teknoo/bridge-phpdi-symfony

## [0.0.4] - 2020-09-04
### Dev release
- Cluster credentials are not mandatory

## [0.0.3] - 2020-09-03
### Dev release
- Fix Volume building in Docker when there are several volume to make.

## [0.0.2] - 2020-09-02
### Dev release
- Change parameter name from poc to lib (replace `app.` by `teknoo.east.paas.`)
- Temp dir in docker and kubernetes clients must now defined via the DI

## [0.0.1] - 2020-09-01
### Dev Release
- First release from PoC
