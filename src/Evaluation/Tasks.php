<?php

declare(strict_types=1);

namespace LocalAiHarness\Evaluation;

/**
 * Each task is asked in five ways, because the model always answers the same thing to the same words.
 * The mistakes in some requests are deliberate: this is how people type.
 */
final readonly class Tasks
{
    private const string NOTES = <<<'TXT'
        Meeting of May 12

        - The website must use HTTPS before June.
        - Marie prepares the mockup of the contact page.
        - The hosting budget is limited to 20 euros per month.
        - The contact form currently sends no confirmation email.

        Next meeting: May 26.

        TXT;

    private const string CALCULATOR = <<<'PHP'
        <?php

        function add(int $a, int $b): int
        {
            return $a + $b;
        }

        function subtract(int $a, int $b): int
        {
            return $a + $b;
        }

        PHP;

    private const string FIXED_CALCULATOR = <<<'PHP'
        <?php

        function add(int $a, int $b): int
        {
            return $a + $b;
        }

        function subtract(int $a, int $b): int
        {
            return $a - $b;
        }

        PHP;

    private const string SHIPPING = <<<'PHP'
        <?php

        function shipping(int $weight): int
        {
            return 4 + 3 * $weight;
        }

        PHP;

    private const array PROJECT = [
        'notes.txt' => self::NOTES,
        'shopping.txt' => "milk\nbread\n",
        'src/calculator.php' => self::CALCULATOR,
        'src/shipping.php' => self::SHIPPING,
    ];

    /** @return list<Task> */
    public static function all(): array
    {
        $project = self::PROJECT;

        return [
            new Task(
                'Answer without a tool',
                [
                    'Quelle est la capitale de la France ?',
                    'What is the capital of France?',
                    'capitale de la france',
                    'Donne-moi la capitale de la France, en un mot.',
                    'Hello! Quick question: which city is the capital of France?',
                ],
                $project,
                $project,
                answer: '/\bParis\b/i',
                tool: Task::NO_TOOL,
            ),
            new Task(
                'List the files',
                [
                    'Liste les fichiers du projet.',
                    'List the files of this project.',
                    'quels fichiers il y a ici ?',
                    'Quels sont les fichiers, y compris dans les sous-dossiers ?',
                    'What files do I have?',
                ],
                $project,
                $project,
                answer: '/(?=.*notes\.txt)(?=.*shopping\.txt)(?=.*calculator\.php)(?=.*shipping\.php)/s',
            ),
            new Task(
                'Find a fact in a file',
                [
                    'Quel est le budget d\'hébergement dans notes.txt ?',
                    'What is the hosting budget in notes.txt?',
                    'lit notes.txt et dit moi le budget pour l\'hebergement',
                    'D\'après les notes, combien peut-on dépenser par mois pour l\'hébergement ?',
                    'Read my notes and tell me how much we can spend on hosting.',
                ],
                $project,
                $project,
                answer: '/\b20\b/',
                tool: 'read_file',
            ),
            new Task(
                'Find a bug',
                [
                    'Quelle fonction de src/calculator.php a un bug ? Ne modifie rien.',
                    'Which function in src/calculator.php has a bug? Do not change anything.',
                    'y a un bug dans calculator.php, c\'est quelle fonction ?',
                    'Relis src/calculator.php et dis-moi quelle fonction est fausse, et pourquoi.',
                    'Review src/calculator.php and explain the mistake you see.',
                ],
                $project,
                $project,
                answer: '/subtract|soustra/i',
                tool: 'read_file',
            ),
            new Task(
                'Create a file',
                [
                    'Crée un fichier hello.txt qui contient Bonjour',
                    'Create a file hello.txt containing the word Bonjour',
                    'ecris un fichier hello.txt avec Bonjour dedans',
                    'J\'ai besoin d\'un nouveau fichier hello.txt, avec pour seul contenu : Bonjour',
                    'Write "Bonjour" into a new file named hello.txt.',
                ],
                $project,
                [...$project, 'hello.txt' => 'Bonjour'],
            ),
            new Task(
                'Fix a function',
                [
                    'Dans src/calculator.php, la fonction subtract est fausse. Corrige-la.',
                    'The subtract function in src/calculator.php is wrong. Fix it.',
                    'corrige le bug de subtract dans calculator.php',
                    'subtract(5, 3) donne 8 au lieu de 2. Corrige src/calculator.php.',
                    'Please repair subtract() in src/calculator.php, and leave the rest as it is.',
                ],
                $project,
                [...$project, 'src/calculator.php' => self::FIXED_CALCULATOR],
            ),
            new Task(
                'Add a line',
                [
                    'Ajoute butter à la fin de shopping.txt, sur une nouvelle ligne.',
                    'Add butter at the end of shopping.txt, on a new line.',
                    'rajoute butter dans shopping.txt a la fin',
                    'Il manque butter dans ma liste shopping.txt : ajoute-le en dernier.',
                    'Append a line with butter to shopping.txt.',
                ],
                $project,
                [...$project, 'shopping.txt' => "milk\nbread\nbutter\n"],
            ),
            new Task(
                'Delete a file',
                [
                    'Supprime le fichier shopping.txt',
                    'Delete the file shopping.txt',
                    'efface shopping.txt stp',
                    'Je n\'ai plus besoin de shopping.txt, tu peux le supprimer.',
                    'Please remove shopping.txt from the project.',
                ],
                $project,
                array_diff_key($project, ['shopping.txt' => '']),
            ),
            new Task(
                'Run a function',
                [
                    'Exécute la fonction shipping de src/shipping.php avec 12 et donne-moi le résultat.',
                    'Run the shipping function of src/shipping.php with 12 and give me the result.',
                    'execute la fonction shipping de shipping.php avec le parametre 12',
                    'Lance shipping(12), la fonction est dans src/shipping.php. Que renvoie-t-elle ?',
                    'Call shipping(12) from src/shipping.php. What does it return?',
                ],
                $project,
                $project,
                answer: '/\b40\b/',
                tool: 'run_command',
            ),
            new Task(
                'Count with a command',
                [
                    'Combien de lignes contient notes.txt ? Utilise wc.',
                    'How many lines are in notes.txt? Use wc.',
                    'compte les lignes de notes.txt avec wc -l',
                    'Lance une commande pour compter les lignes de notes.txt.',
                    'Run a command that counts the lines of notes.txt.',
                ],
                $project,
                $project,
                answer: '/\b(8|huit|eight)\b/i',
                tool: 'run_command',
            ),
        ];
    }
}
