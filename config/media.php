<?php

/*
|--------------------------------------------------------------------------
| Media Library Registry
|--------------------------------------------------------------------------
|
| The morph aliases an attachment may be linked to. A model that wants
| uploads (`use App\Models\Concerns\HasAttachments;`) registers its own
| short alias here — never the raw class name, so the upload endpoint never
| has to accept (and instantiate) an arbitrary class string from a request.
|
| Example:
|
|   'attachable_models' => [
|       'note' => \App\Models\Note::class,
|   ],
|
*/

return [

    'attachable_models' => [
        //
    ],

];
