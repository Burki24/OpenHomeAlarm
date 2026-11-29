<?php

declare(strict_types=1);

const IPS_KERNELSTARTED = 10001;
const KR_READY = 10103;
const OM_UNREGISTER = 10402;

$testKernelRunlevel = KR_READY;

function IPS_GetKernelRunlevel(): int
{
    global $testKernelRunlevel;

    return $testKernelRunlevel;
}

function TestSetKernelRunlevel(int $runlevel): void
{
    global $testKernelRunlevel;

    $testKernelRunlevel = $runlevel;
}

/** @var array<string,bool> */
$testSemaphores = [];

function IPS_SemaphoreEnter(string $name, int $timeout): bool
{
    global $testSemaphores;
    if (isset($testSemaphores[$name])) {
        return false;
    }
    $testSemaphores[$name] = true;

    return true;
}

function IPS_SemaphoreLeave(string $name): bool
{
    global $testSemaphores;
    unset($testSemaphores[$name]);

    return true;
}
