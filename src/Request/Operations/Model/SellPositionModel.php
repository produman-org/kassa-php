<?php

declare(strict_types=1);

namespace ProdumanApi\Request\Operations\Model;

use ProdumanApi\Request\Orders\Model\PositionModel;

class SellPositionModel extends PositionModel
{
    /** Товарная группа из доступных групп кассы. */
    public ?int $markingGroup = null;

    /**
     * Исходный скан с разделителями GS. Для целой марки или КИН поле partial равно null.
     *
     * @var list<array{code: string, partial: array{quantity: string, packageQuantity: string}|null}>|null
     */
    public ?array $marks = null;
}
