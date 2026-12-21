<?php

namespace Wepesi\Core\Database\Traits;

use Wepesi\Core\Database\Providers\Contracts\WhereBuilderContracts;

/**
 * @package Wepesi\Core\Database
 * @template DBWhereCondition
 * *
 */
trait DBWhereCondition
{
    /**
     * @param WhereBuilderContracts|array $whereBuilder
     * @return array|void
     */
    public function getCondition(WhereBuilderContracts|array $whereBuilder)
    {
        $isObjectBuilder = false;
        $where = $whereBuilder;
        if ($whereBuilder instanceof WhereBuilderContracts) {
            $isObjectBuilder = true;
            $where = $whereBuilder->generate();
            $len = count($where);
        } else {
            if (count($where) === 0) {
                return;
            }
            $where = self::normalizeArrayConditions($where);
            $len = count($where);
        }
        if (count($where) == 0) return;
        $fieldValues = [];
        $params = [];
        // attribute for array conditions
        $logicalOperators = ['or', 'not'];
        $allowed_comparison_operators = ['=', '!=', '<>', '>', '>=', '<', '<=', 'like', 'not like'];
        //
        $index = 1;
        $whereConditionParams = '';
        foreach ($where as $object) {
            if ($isObjectBuilder) {
                // check the field exist and defined by default one
                $whereConditionParams .= $object->field_name . ' ' . trim((string)$object->comparison) . ' ? ';
                $fieldValues[] = $object->field_value;

                $params[$object->field_name] = $object->field_value;
                if ($index < $len) {
                    $whereConditionParams .= $object->operator;
                }
            } else {
                $logicalOperator = ' and ';
                $notComparison = '';
                // check if there is a logical operator `or`||`and`
                if (isset($object[3])) {
                    // check id the defined operation exists in our defined tables
                    $logicalOperator = in_array(strtolower($object[3]), $logicalOperators) ? $object[3] : ' and ';
                    if (trim($logicalOperator) === 'not') {
                        $notComparison = ' not ';
                    }
                }
                // array syntax: [field, operator, value, logical_operator]
                $comparison_operator = '=';
                if (isset($object[1]) && is_string($object[1])) {
                    $requested_operator = strtolower(trim($object[1]));
                    if (!in_array($requested_operator, $allowed_comparison_operators, true)) {
                        throw new \InvalidArgumentException(sprintf('Unsupported comparison operator `%s`', $object[1]));
                    }
                    $comparison_operator = ' ' . $requested_operator;
                }
                $fieldValue = $object[2] ?? '';
                $fieldName = strlen(trim($object[0])) > 0 ? trim($object[0]) : 'id';
                $params[$fieldName] = $fieldValue;
                $fieldValues[] = $fieldValue;
                // check the field exist and defined by default one
                $whereConditionParams .= $notComparison . $fieldName . $comparison_operator . ' ? ';
                //
                if ($index < $len) {
                    if ($logicalOperator != 'not') {
                        $whereConditionParams .= $logicalOperator;
                    }
                }
            }
            $index++;
        }

        return [
            'field' => 'WHERE ' . $whereConditionParams,
            'value' => $fieldValues,
            'params' => $params
        ];
    }

    /**
     * Accept every documented array syntax and return a list of
     * `[field, operator, value, logical_operator?]` conditions:
     * - `['id' => 1, 'role' => 'admin']` (associative, equality)
     * - `['age', '>', 18]` (single condition)
     * - `[['age', '>', 18], ['role', '=', 'admin', 'or']]` (list of conditions)
     * @param array<int|string, mixed> $where
     * @return array<int, mixed>
     */
    private static function normalizeArrayConditions(array $where): array
    {
        if (array_is_list($where)) {
            return is_array($where[0]) ? $where : [$where];
        }
        $conditions = [];
        foreach ($where as $field => $value) {
            $conditions[] = [(string)$field, '=', $value];
        }
        return $conditions;
    }
}
