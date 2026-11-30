<?php

use App\Models\User;

return [
    'cookie' => 'msm-operation-portal',
    'internal_project_roles' => ['admin', ...User::OPERATIONS_ROLES],
];
