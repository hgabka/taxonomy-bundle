<?php

namespace Hgabka\TaxonomyBundle\Command;

use Doctrine\ORM\Mapping\MappingException;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Hgabka\TaxonomyBundle\Prune\TaxonomyPruner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Takes away what is left of the terms: the assignments of external fields whose entity is gone are deleted; the terms of a
 * taxonomy that is not configured, the roots that are twice and the terms that are too deep are only listed.
 */
#[AsCommand(name: 'hgabka:taxonomy:prune', description: 'Deletes the assignments of entities that are gone, lists the terms of taxonomies that are not configured or too deep')]
final class PruneCommand extends Command
{
    public function __construct(private readonly TaxonomyPruner $pruner)
    {
        parent::__construct();
    }

    /**
     * @throws InvalidArgumentException
     */
    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only tell what would be deleted');
    }

    /**
     * @throws InvalidArgumentException
     * @throws MappingException
     * @throws NoResultException
     * @throws NonUniqueResultException
     * @throws \InvalidArgumentException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dry = (bool) $input->getOption('dry-run');

        $orphans = $this->pruner->orphanAssignments(!$dry);
        if ([] === $orphans) {
            $io->writeln('No assignment of an entity that is gone.');
        }
        foreach ($orphans as $class => $count) {
            $io->writeln(sprintf('%s: %d assignment(s) of entities that are gone %s.', $class, $count, $dry ? 'would be deleted' : 'deleted'));
        }

        $report = false;
        foreach ($this->pruner->unknownTaxonomies() as $code => $count) {
            $io->warning(sprintf('The taxonomy "%s" is not configured, but has %d term(s): configure it again, or delete the terms.', $code, $count));
            $report = true;
        }
        foreach ($this->pruner->duplicateRoots() as $code => $count) {
            $io->warning(sprintf('The taxonomy "%s" has %d hidden roots (the oldest is used): ask for help before changing the tree.', $code, $count));
            $report = true;
        }
        foreach ($this->pruner->tooDeep() as $code => $count) {
            $io->warning(sprintf('The taxonomy "%s" has %d term(s) deeper than its max_depth: they stay, move them up to be rid of the warning.', $code, $count));
            $report = true;
        }

        if (!$report) {
            $io->success('Nothing else to report.');
        }

        return Command::SUCCESS;
    }
}
