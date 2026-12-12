<?php

declare(strict_types=1);

namespace App\Connectors\Contracts;

use App\Connectors\Data\LibraryAd;

interface AdLibrary extends Connector
{
    /**
     * @param  list<string>  $countries  ISO country codes
     * @return list<LibraryAd>
     */
    public function search(string $searchTerms, array $countries, int $limit = 10): array;
}
