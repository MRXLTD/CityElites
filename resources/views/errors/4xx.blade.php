@include('errors.page', ['eyebrow' => 'Error '.$exception->getStatusCode(), 'title' => 'That didn’t work', 'body' => 'What was asked for isn’t possible like this. Go back and try it another way.'])
