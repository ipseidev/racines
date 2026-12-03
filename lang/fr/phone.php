<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| La ligne téléphonique : ce que la voix dit
|--------------------------------------------------------------------------
|
| Lu par une voix de synthèse à une personne qui a souvent plus de 85 ans et
| entend parfois mal : des phrases courtes, une idée par phrase, aucune touche
| à retenir. La voix dit ce qu'elle est (doc 04 §1, AI Act art. 50), et dit
| qu'on enregistre avant d'enregistrer (CNIL). Elle ne dit jamais que
| l'histoire « est enregistrée » : à la fin de l'appel, le stockage ne l'a pas
| encore confirmé (bloc 04).
|
| En français seulement, comme les SMS et les courriels.
|
*/

return [
    'unknown_caller' => 'Bonjour. Ce numéro permet de raconter ses souvenirs à :brand. Nous ne reconnaissons pas le numéro depuis lequel vous appelez. Demandez à la personne qui vous a offert :brand de nous écrire, puis rappelez-nous. Au revoir.',

    'nothing_pending' => 'Bonjour :name. Vous n’avez pas de question en attente pour le moment. La prochaine vous attendra bientôt. À bientôt.',
    'nothing_pending_tu' => 'Bonjour :name. Tu n’as pas de question en attente pour le moment. La prochaine t’attendra bientôt. À bientôt.',

    'greeting' => 'Bonjour :name, ici :brand.',
    'greeting_tu' => 'Bonjour :name, ici :brand.',

    'disclosure' => 'Ce message vous est lu par une voix de synthèse. Votre réponse sera enregistrée pour votre livre, et rien ne sera partagé sans votre accord.',
    'disclosure_tu' => 'Ce message t’est lu par une voix de synthèse. Ta réponse sera enregistrée pour ton livre, et rien ne sera partagé sans ton accord.',

    'question' => 'Voici votre question. :question',
    'question_tu' => 'Voici ta question. :question',

    'repeat' => 'Je répète. :question',

    'instructions' => 'Après le bip, prenez tout votre temps. Je ne vous interromprai pas. Quand vous avez terminé, raccrochez simplement.',
    'instructions_tu' => 'Après le bip, prends tout ton temps. Je ne t’interromprai pas. Quand tu as terminé, raccroche simplement.',

    'goodbye' => 'Merci :name, et à bientôt.',
    'goodbye_tu' => 'Merci :name, et à bientôt.',
];
