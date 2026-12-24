<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Records;

use Illuminate\Support\Facades\Schema;

/**
 * How the learner record tables compare the user and entry ids they store.
 *
 * An id is compared case-sensitively. SQLite and PostgreSQL do so by default;
 * MySQL and MariaDB compare with the connection's collation, which ignores case,
 * so `abc` and `ABC` would share one enrollment. The binary collation still pads
 * trailing spaces, as both databases' `utf8mb4_bin` does.
 */
final class LearnerIds
{
    /**
     * The collation an id column takes on the connection the migrations run on.
     *
     * @return ?string A binary collation on MySQL and MariaDB, or null to keep the database's default.
     */
    public static function collation(): ?string
    {
        return in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true) ? 'utf8mb4_bin' : null;
    }
}
