<?php

namespace Wexample\SymfonyAi\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Wexample\SymfonyAi\Service\AgentBackToolsService;
use Wexample\SymfonyAi\Traits\SymfonyAiBundleClassTrait;
use Wexample\SymfonyHelpers\Command\AbstractBundleCommand;
use Wexample\SymfonyHelpers\Service\BundleService;

/**
 * The tools an agent finds on the server, declared to its model beside the
 * page's — and one of them run, as a user, to see what the agent would read.
 *
 *     ai:agent-tools
 *     ai:agent-tools --run=list_pages --arguments='{"query":"model"}' --user=me@example.org
 */
class AgentToolsCommand extends AbstractBundleCommand
{
    use SymfonyAiBundleClassTrait;

    private const string OPTION_RUN = 'run';
    private const string OPTION_ARGUMENTS = 'arguments';
    private const string OPTION_USER = 'user';

    public function __construct(
        BundleService $bundleService,
        private readonly AgentBackToolsService $agentBackTools,
        #[Autowire(service: 'security.user_providers')]
        private readonly UserProviderInterface $userProvider,
        ?string $name = null,
    ) {
        parent::__construct($bundleService, $name);
    }

    protected function configure(): void
    {
        parent::configure();

        $this
            ->setDescription('List the tools an agent runs on the server, or run one as a user.')
            ->addOption(self::OPTION_RUN, null, InputOption::VALUE_REQUIRED, 'The tool to run')
            ->addOption(self::OPTION_ARGUMENTS, null, InputOption::VALUE_REQUIRED, 'Its arguments, as JSON', '{}')
            ->addOption(self::OPTION_USER, null, InputOption::VALUE_REQUIRED, 'Who it runs as, by identifier');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $name = $input->getOption(self::OPTION_RUN);
        $identifier = $input->getOption(self::OPTION_USER);
        $user = $identifier ? $this->userProvider->loadUserByIdentifier($identifier) : null;

        if (! $name) {
            $io->table(
                ['Name', 'Read only', 'Description'],
                array_map(
                    static fn (array $definition): array => [
                        $definition['name'],
                        ($definition['annotations']['readOnlyHint'] ?? false) ? 'yes' : '',
                        $definition['description'],
                    ],
                    // What this user is offered, when one is said.
                    $this->agentBackTools->runAs($user, fn (): array => $this->agentBackTools->definitions())
                )
            );

            return Command::SUCCESS;
        }

        $arguments = json_decode((string) $input->getOption(self::OPTION_ARGUMENTS), true);

        $output->writeln(json_encode(
            $this->agentBackTools->answer(['name' => $name, 'arguments' => is_array($arguments) ? $arguments : []], $user),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));

        return Command::SUCCESS;
    }
}
