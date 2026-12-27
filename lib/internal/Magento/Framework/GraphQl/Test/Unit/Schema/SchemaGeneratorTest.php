<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\GraphQl\Test\Unit\Schema;

use GraphQL\Type\Definition\Type;
use Magento\Framework\Config\DataInterface;
use Magento\Framework\GraphQl\Config;
use Magento\Framework\GraphQl\Config\ConfigElementFactoryInterface;
use Magento\Framework\GraphQl\Query\Fields;
use Magento\Framework\GraphQl\Schema\SchemaGenerator;
use Magento\Framework\GraphQl\Schema\Type\ObjectType;
use Magento\Framework\GraphQl\Schema\Type\TypeRegistry;
use Magento\Framework\GraphQl\SchemaFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SchemaGeneratorTest extends TestCase
{
    /**
     * @return array
     */
    public static function mutationFields(): array
    {
        return [
            'read only' => [[]],
            'write enabled' => [['save' => ['type' => Type::boolean()]]],
        ];
    }

    /**
     * @param array $fields
     * @return void
     */
    #[DataProvider('mutationFields')]
    public function testIncludesOnlyPopulatedMutationRoot(array $fields): void
    {
        $query = new ObjectType(['name' => 'Query', 'fields' => ['lookup' => ['type' => Type::string()]]]);
        $mutation = new ObjectType(['name' => 'Mutation', 'fields' => $fields]);
        $data = $this->createStub(DataInterface::class);
        $data->method('get')->willReturnMap([
            ['Mutation/fields', null, $fields],
            [null, null, [
                ['name' => 'Query', 'type' => 'graphql_type'],
                ['name' => 'Mutation', 'type' => 'graphql_type', 'fields' => $fields],
            ]],
        ]);
        $config = new Config(
            $data,
            $this->createStub(ConfigElementFactoryInterface::class),
            $this->createStub(Fields::class)
        );
        $types = $this->createStub(TypeRegistry::class);
        $types->method('get')->willReturnMap([['Query', $query], ['Mutation', $mutation]]);
        $schema = (new SchemaGenerator(new SchemaFactory(), $config, $types))->generate();

        self::assertSame($query, $schema->getQueryType());
        self::assertSame($fields ? $mutation : null, $schema->getMutationType());
        self::assertSame($fields ? $mutation : null, $schema->getType('Mutation'));
        self::assertSame([], $schema->validate());
    }
}
