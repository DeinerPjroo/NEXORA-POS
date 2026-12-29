<?php

// Called only by the experimental CLI evaluator; no application registration.
final class B4MigrationPreparation
{
    public static function repository(callable $exists, callable $guarded, callable $install): void
    {
        if ($exists()) {
            throw new RuntimeException('New fixture repository must not already exist');
        }
        $guarded('repository:install', static function () use ($exists, $install) {
            if ($install() !== 0) {
                throw new RuntimeException('Repository installation failed');
            }
            if (! $exists()) {
                throw new RuntimeException('Repository installation not confirmed');
            }
        });
    }
}
