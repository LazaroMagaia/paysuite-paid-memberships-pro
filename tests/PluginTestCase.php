<?php


use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

abstract class PluginTestCase extends TestCase
{

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();

        Functions\stubTranslationFunctions();
        Functions\when('plugin_dir_path')->justReturn('/tmp/paysuite/');
        Functions\when('plugin_basename')->justReturn('paysuite/paysuite-payment-gateway.php');

        // Carregados depois do Brain Monkey estar activo (usam add_action/add_filter).
        $root = dirname(__DIR__);
        require_once $root . '/paysuite-payment-gateway.php';
        require_once $root . '/includes/class-pmprogateway-paysuite.php';

        MemberOrder::$fixture = null;
        MemberOrder::$last_saved = null;
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Simula pmpro_getOption() com os valores dados.
     */
    protected function options(array $options): void
    {
        Functions\when('pmpro_getOption')->alias(
            function ($key) use ($options) {
                return $options[$key] ?? '';
            }
        );
    }
}