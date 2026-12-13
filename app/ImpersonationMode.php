<?php

namespace App;

enum ImpersonationMode: string
{
    case Full = 'full';
    case ReadOnly = 'read_only';
}
