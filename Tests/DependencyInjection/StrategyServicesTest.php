<?php

namespace LePhare\ImportBundle\Tests\DependencyInjection;

use Doctrine\DBAL\Connection;
use LePhare\Import\Strategy\StrategyInterface;
use LePhare\Import\Strategy\StrategyRepository;
use LePhare\ImportBundle\DependencyInjection\Compiler\ImportStrategyPass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;

/**
 * @covers \LePhare\ImportBundle\DependencyInjection\Compiler\ImportStrategyPass
 *
 * @internal
 */
class StrategyServicesTest extends TestCase
{
    private const STRATEGIES = [
        'lephare_import.strategy.insert_or_update' => 'insert_or_update',
        'lephare_import.strategy.insert_ignore' => 'insert_ignore',
        'lephare_import.strategy.insert' => 'insert',
        'lephare_import.strategy.update' => 'update',
    ];

    private ContainerBuilder $container;

    protected function setUp(): void
    {
        $this->container = new ContainerBuilder();
        (new PhpFileLoader($this->container, new FileLocator(__DIR__.'/../../Resources/config')))->load('services.php');
    }

    public function testEveryStrategyIsTagged(): void
    {
        $this->assertSame(
            array_keys(self::STRATEGIES),
            array_keys($this->container->findTaggedServiceIds('import.strategy'))
        );
    }

    /**
     * @dataProvider provideStrategies
     */
    public function testStrategyServiceCanBeBuiltAndIsNamed(string $id, string $name): void
    {
        $definition = $this->container->getDefinition($id);
        $class = (string) $definition->getClass();

        $this->assertTrue(class_exists($class), sprintf('Class "%s" of service "%s" does not exist', $class, $id));
        $this->assertEquals([new Reference('database_connection')], $definition->getArguments());

        $strategy = new $class($this->createMock(Connection::class));

        $this->assertInstanceOf(StrategyInterface::class, $strategy);
        $this->assertSame($name, $strategy->getName());
    }

    public function provideStrategies(): iterable
    {
        foreach (self::STRATEGIES as $id => $name) {
            yield $name => [$id, $name];
        }
    }

    public function testEveryStrategyIsAddedToTheRepository(): void
    {
        (new ImportStrategyPass())->process($this->container);

        $definition = $this->container->getDefinition('lephare_import.strategy_repository');
        $expectedCalls = array_map(
            static fn (string $id): array => ['addStrategy', [new Reference($id)]],
            array_keys(self::STRATEGIES)
        );

        $this->assertSame(StrategyRepository::class, $definition->getClass());
        $this->assertEquals($expectedCalls, $definition->getMethodCalls());
    }

    public function testRepositoryResolvesStrategiesByName(): void
    {
        $repository = new StrategyRepository();

        foreach (array_keys(self::STRATEGIES) as $id) {
            $class = (string) $this->container->getDefinition($id)->getClass();
            $repository->addStrategy(new $class($this->createMock(Connection::class)));
        }

        foreach (self::STRATEGIES as $name) {
            $strategy = $repository->getStrategy($name);

            $this->assertNotNull($strategy, sprintf('Strategy "%s" is not available', $name));
            $this->assertSame($name, $strategy->getName());
        }
    }
}
