<?php

return [

    /**
     * 🗂️ Columns.
     *
     * The column of the users table that keeps when the account was last invited, added by the migration of
     * the plugin: set while the invitation is pending, cleared once the invited user chooses the password.
     * Don't rename them after migrating: the rollback reads these names.
     */
    'columns' => [
        'invited_at' => 'invited_at',
    ],

];
