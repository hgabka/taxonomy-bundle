<?php

namespace Hgabka\TaxonomyBundle\EventListener;

use Hgabka\TaxonomyBundle\Admin\TermAdmin;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use Hgabka\TaxonomyBundle\Security\TaxonomyAccess;
use InvalidArgumentException;
use Sonata\AdminBundle\Event\ConfigureMenuEvent;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The taxonomies in the sidebar menu of the Sonata admin, in the group of the admin of the terms: one item for each
 * taxonomy the user may work with (the roles of the admin and the role of the taxonomy), with the icon of the taxonomy.
 * The item leads to the tree of the taxonomy.
 */
#[AsEventListener(event: ConfigureMenuEvent::SIDEBAR, method: 'addMenuItems')]
final readonly class AdminMenuListener
{
    public const string GROUP = 'hg_taxonomy.group';

    public function __construct(
        #[Autowire(service: 'hg_taxonomy.admin.term')]
        private TermAdmin $admin,
        private TaxonomyAccess $access,
        private TermRepository $terms,
        private RequestStack $requests,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     * @throws BadRequestException
     */
    public function addMenuItems(ConfigureMenuEvent $event): void
    {
        if (!$this->admin->hasAccess('list')) {
            return;
        }

        $group = $event->getMenu()->getChild(self::GROUP);
        if (null === $group) {
            return;
        }

        // the item of the admin itself leads to no taxonomy: the taxonomies take its place
        foreach (array_keys($group->getChildren()) as $key) {
            $group->removeChild((string) $key);
        }

        $active = $this->activeTaxonomy();
        foreach ($this->access->accessible() as $code => $taxonomy) {
            $item = $group->addChild((string) $code, $this->admin->generateMenuUrl('list', ['taxonomy' => $code]) + [
                'label' => $this->translator->trans($taxonomy->getName(), [], 'messages'),
            ]);
            $item->setExtra('icon', '<i class="' . htmlspecialchars($taxonomy->getIcon()) . '"></i>');
            if ($code === $active) {
                $item->setCurrent(true);
            }
        }
    }

    /**
     * The taxonomy the page is on: the admin of the terms, with the code of a taxonomy or the id of a term.
     *
     * @throws BadRequestException
     */
    private function activeTaxonomy(): ?string
    {
        $request = $this->requests->getCurrentRequest();
        if (null === $request || 'hg_taxonomy.admin.term' !== $request->attributes->get('_sonata_admin')) {
            return null;
        }

        $code = $request->query->get('taxonomy');
        if (is_string($code) && '' !== $code) {
            return $code;
        }

        $id = $request->attributes->get('id') ?? $request->query->get('id');
        $term = is_scalar($id) && ctype_digit((string) $id) ? $this->terms->find((int) $id) : null;

        return $term instanceof Term ? $term->getTaxonomy() : null;
    }
}
