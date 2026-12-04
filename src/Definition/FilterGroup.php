<?php

namespace Ssjowowo\FilamentReportSuite\Definition;

final readonly class FilterGroup
{
    /**
     * @param  list<FilterCondition|FilterGroup>  $conditions
     */
    public function __construct(
        public FilterMatch $match = FilterMatch::All,
        public array $conditions = [],
    ) {}

    /**
     * @param  array{match?: string, conditions?: list<array<string, mixed>>}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            match: FilterMatch::tryFrom((string) ($data['match'] ?? '')) ?? FilterMatch::All,
            conditions: array_map(
                fn (array $condition): FilterCondition|FilterGroup => ($condition['type'] ?? 'condition') === 'group'
                    ? self::fromArray($condition)
                    : FilterCondition::fromArray($condition),
                $data['conditions'] ?? [],
            ),
        );
    }

    /**
     * Conditions whose values are asked for when the report runs.
     *
     * @return list<FilterCondition>
     */
    public function parameterConditions(): array
    {
        $conditions = [];

        foreach ($this->conditions as $condition) {
            if ($condition instanceof self) {
                array_push($conditions, ...$condition->parameterConditions());
            } elseif ($condition->isParameter()) {
                $conditions[] = $condition;
            }
        }

        return $conditions;
    }

    /**
     * @return array{type: 'group', match: string, conditions: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'type' => 'group',
            'match' => $this->match->value,
            'conditions' => array_map(fn (FilterCondition|FilterGroup $condition): array => $condition->toArray(), $this->conditions),
        ];
    }
}
