@include('errors.page', ['eyebrow' => 'Error '.$exception->getStatusCode(), 'title' => 'Something broke on our side', 'body' => 'It isn’t you. Please try again in a moment.', 'again' => true])
