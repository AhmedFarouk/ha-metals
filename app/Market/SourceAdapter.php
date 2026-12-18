<?php
declare(strict_types=1);
namespace HM5\Market;

interface SourceAdapter
{
    public function fetch(array $source):AdapterResult;
}
