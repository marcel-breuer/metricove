<?php

namespace App\Services\Automations;

enum AutomationAction: string
{
    case AddShoppingItem = 'add_shopping_item';
    case CreateTask = 'create_task';
    case CreateNotification = 'create_notification';
}
