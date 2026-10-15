<?php

return [

    /**
     * 🔐 User Column.
     *
     * When the account was last invited: set while the invitation is pending, cleared once the invited
     * user chooses the password. Don't rename it after migrating: the rollback reads this name.
     */
    'column' => 'invited_at',

];
