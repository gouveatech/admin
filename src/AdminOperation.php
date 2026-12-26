<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

enum AdminOperation: string
{
    case INDEX = 'index';
    case VIEW = 'view';
    case CREATE = 'create';
    case UPDATE = 'update';
    case DELETE = 'delete';
}
