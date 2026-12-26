<?php

namespace Tests\Unit;

use FreeBuu\LaravelFilterable\AbstractFilter;
use FreeBuu\LaravelFilterable\FilteredResponse;
use FreeBuu\LaravelFilterable\Params\FilterCaseEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaginationTest extends TestCase
{
    public static function providePaging(): array
    {
        return [
            'nothing asked' => [[], [], 10, 0],
            'asked in the query' => [['limit' => '5', 'offset' => '7'], [], 5, 7],
            'above the maximum' => [['limit' => '500'], [], 20, 0],
            'zero is no size' => [['limit' => '0'], [], 10, 0],
            'negative is no size' => [['limit' => '-1', 'offset' => '-5'], [], 10, 0],
            'not a number' => [['limit' => 'all', 'offset' => 'x'], [], 10, 0],
            'a list' => [['limit' => ['1'], 'offset' => ['1']], [], 10, 0],
            'a body asks for everything' => [[], ['limit' => 0, 'offset' => 3], 10, 0],
            'a body against the query' => [['limit' => '5'], ['limit' => 0], 5, 0],
        ];
    }

    #[DataProvider('providePaging')]
    public function testPagingIsReadFromTheQueryStringOnly(array $query, array $body, int $limit, int $offset): void
    {
        $sql = $this->paged($this->filter($query, $body));

        $this->assertSame($limit, $sql->limit);
        $this->assertSame($offset, $sql->offset);
    }

    public function testWithoutMaximumZeroMeansNoLimit(): void
    {
        $sql = $this->paged($this->filter(['limit' => '0'], [], maxLimit: 0));

        $this->assertNull($sql->limit);
    }

    public function testPureInBodyKeepsEagerLoads(): void
    {
        $this->assertNotEmpty($this->filter([], ['pure' => 1])->getBuilder()->getEagerLoads());
        $this->assertEmpty($this->filter(['pure' => '1'], [])->getBuilder()->getEagerLoads());
    }

    private function filter(array $query, array $body, int $maxLimit = 20): AbstractFilter
    {
        $request = Request::create(
            '/posts?' . http_build_query($query),
            'GET',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode($body),
        );

        return PaginationTestFilter::create((new PaginationTestPost())->newQuery(), $request)->setMaxLimit($maxLimit);
    }

    /** The query as the response is about to run it. */
    private function paged(AbstractFilter $filter): QueryBuilder
    {
        $builder = (new \ReflectionProperty(FilteredResponse::class, 'builder'))->getValue($filter->response());

        return $builder->getQuery();
    }
}

class PaginationTestPost extends Model
{
    protected $table = 'posts';
    protected $with = ['author'];
}

class PaginationTestFilter extends AbstractFilter
{
    protected ?int $limit = 10;

    protected function getFilterableFields(FilterCaseEnum $case): array
    {
        return [];
    }
}
