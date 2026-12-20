<?php

namespace App\Models\Concerns;

use Illuminate\Database\Connection;
use RuntimeException;

trait HasTransactionalPersistence
{
    abstract public function getConnection();

    public function save(array $options = [])
    {
        /** @var Connection $connection */
        $connection = $this->getConnection();

        return $connection->transaction(function () use ($options) {
            $saved = parent::save($options);

            if ($saved === false) {
                throw new RuntimeException(
                    'Transactional model persistence was cancelled.',
                );
            }

            return $saved;
        });
    }

    public function delete()
    {
        /** @var Connection $connection */
        $connection = $this->getConnection();

        return $connection->transaction(function () {
            $deleted = parent::delete();

            if ($deleted === false) {
                throw new RuntimeException(
                    'Transactional model deletion was cancelled.',
                );
            }

            return $deleted;
        });
    }
}
