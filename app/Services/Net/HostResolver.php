<?php

namespace App\Services\Net;

/**
 * DNS lookup, injectable so tests can script answers (and DNS rebinding).
 */
interface HostResolver
{
    /**
     * Every A / AAAA address of the host (an IP literal resolves to itself);
     * empty when it does not resolve.
     *
     * @return list<string>
     */
    public function resolve(string $host): array;
}
