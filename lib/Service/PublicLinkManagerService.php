<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Service;

use DateTime;
use OCA\ProofingGallery\AppInfo\Application;
use OCA\ProofingGallery\Db\Gallery;
use OCA\ProofingGallery\Db\GalleryMapper;
use OCA\ProofingGallery\Db\CustomDomainRepository;
use OCA\ProofingGallery\Db\PublicLink;
use OCA\ProofingGallery\Db\PublicLinkMapper;
use OCA\ProofingGallery\Db\PublicLinkRootRepository;
use OCA\ProofingGallery\Domain\DownloadScope;
use OCA\ProofingGallery\Domain\PublicLinkPolicy;
use OCA\ProofingGallery\Dto\PublicLinkConfiguration;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Constants;
use OCP\Files\Folder;
use OCP\IURLGenerator;
use OCP\IDBConnection;
use OCP\Share\IManager;
use OCP\Share\IShare;
use OCP\Share\Exceptions\ShareNotFound;
use Psr\Log\LoggerInterface;

final class PublicLinkManagerService {
	use TTransactional;

	public function __construct(
		private PublicLinkMapper $links,
		private GalleryMapper $galleries,
		private PublicLinkPolicyService $policies,
		private PublicLinkInheritanceService $inheritance,
		private PublicLinkScopeService $scopes,
		private PrimaryPublicLinkSynchronizer $primaryLinks,
		private FolderService $folders,
		private IManager $shareManager,
		private ITimeFactory $clock,
		private IURLGenerator $urls,
		private ShareAuditService $audit,
		private IDBConnection $db,
		private LoggerInterface $logger,
		private CustomDomainRepository $customDomains,
		private CapabilityPolicyService $capabilities,
		private GalleryReadinessService $readiness,
		private ReviewWorkflowService $reviews,
		private PublicLinkAnchorService $anchors,
		private PublicLinkRootRepository $rootRows,
		private PolicyService $instancePolicies,
		private PublicShareRecoveryService $recovery,
		private PublicShareTargetService $targets,
	) {
	}

	/** @return array{items: list<array<string, mixed>>, presets: array<string, array<string, bool|string>>} */
	public function list(Gallery $gallery): array {
		$gallery = $this->galleries->find((int)$gallery->getId());
		if ($gallery->getShareToken() !== null) {
			try {
				$this->links->findPrimary((int)$gallery->getId());
			} catch (DoesNotExistException) {
				// Legacy galleries may need a primary row. Only this write needs a
				// lifecycle lock; ordinary parallel GETs read persisted link state.
				$this->recovery->locked((int)$gallery->getId(), function () use ($gallery): void {
					$this->primaryLinks->ensurePrimary($this->galleries->find((int)$gallery->getId()));
				});
			}
		}
		$links = $this->links->findForGallery((int)$gallery->getId());
		$expirations = $this->expirations($links);
		$protected = $this->passwordProtected($links);
		$existing = $this->existingShares($links);
		return [
			'items' => array_map(fn (PublicLink $link): array => $this->present($gallery, $link, $expirations, $protected, $existing), $links),
			'presets' => $this->policies->presets(),
		];
	}

	/** @param list<int> $ids
	 * @return array<int, array<string, mixed>> */
	public function presentMany(Gallery $gallery, array $ids): array {
		$ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
		$result = [];
		$links = $this->links->findForGalleryIds((int)$gallery->getId(), $ids);
		$expirations = $this->expirations($links);
		$protected = $this->passwordProtected($links);
		$existing = $this->existingShares($links);
		foreach ($links as $link) $result[(int)$link->getId()] = $this->present($gallery, $link, $expirations, $protected, $existing);
		return $result;
	}

	/** @param list<string> $groupRoots
	 * @param callable(int):void|null $persist
	 * @return array<string, mixed>
	 */
	public function create(Gallery $gallery, PublicLinkConfiguration $config, bool $eventOperation = false, ?string $privateRoot = null, array $groupRoots = [], ?callable $persist = null): array {
		return $this->recovery->locked((int)$gallery->getId(), fn (): array => $this->createLocked($this->galleries->find((int)$gallery->getId()), $config, $eventOperation, $privateRoot, $groupRoots, $persist));
	}

	/** @param list<string> $groupRoots
	 * @param callable(int):void|null $persist
	 * @return array<string, mixed>
	 */
	private function createLocked(Gallery $gallery, PublicLinkConfiguration $config, bool $eventOperation, ?string $privateRoot, array $groupRoots, ?callable $persist): array {
		if (in_array('inherit', [$config->feedbackPolicyMode, $config->permissionsPolicyMode, $config->navigationPolicyMode], true)) throw new \InvalidArgumentException('Only the standard primary link can inherit feedback permissions');
		if ($gallery->getDeliveryMode() === 'event' && !$eventOperation) {
			throw new \InvalidArgumentException('Event links are managed by event delivery');
		}
		$this->assertLinkManagementAllowed($gallery, $config, true);
		if (!$eventOperation) $this->primaryLinks->assertBelowLimit($gallery);
		$config = $this->validateScope($gallery, $config);
		$initial = new PublicLink();
		$config = $this->inheritance->configure($gallery, $initial, $config);
		$policyJson = json_encode($config->policy, JSON_THROW_ON_ERROR);
		$roots = $this->stableRoots($gallery, $config->allowedRoots, $privateRoot, $groupRoots);
		$share = $this->newShare($gallery);
		$anchor = $config->allowedRoots === [] ? null : $this->anchors->create($gallery->getOwnerUid());
		try {
			$this->applyShare($share, $gallery, $config, true, $anchor);
			$share = $this->shareManager->createShare($share);
		} catch (\Throwable $exception) {
			if ($anchor !== null) $this->deleteAnchor($anchor, $exception);
			throw $exception;
		}
		$now = $this->clock->getTime();
		$link = new PublicLink();
		$link->setGalleryId($gallery->getId());
		$link->setCoreShareId((int)$share->getId());
		$link->setScopeAnchorId($anchor?->getId());
		$link->setToken($share->getToken());
		$link->setName($config->name);
		$link->setStatus('active');
		$link->setIsPrimary(false);
		$link->setPolicy($policyJson);
		$link->setStartPath($config->startPath);
		$link->setAllowedRootList($config->allowedRoots);
		$link->setScopeMode($config->allowedRoots === [] ? 'legacy' : 'nodes');
		$link->setViewMode($config->viewMode);
		$link->setGroupDepth($config->groupDepth);
		$link->setMinOwnerRating($config->minOwnerRating);
		$link->setPublicLocale($config->publicLocale);
		$link->setReviewEnabled($config->reviewEnabled);
		$link->setReviewDueDate($config->reviewEnabled ? $config->reviewDueDate : null);
		$link->setReviewSelectionMin($config->reviewEnabled ? $config->reviewSelectionMinimum : null);
		$link->setReviewSelectionMax($config->reviewEnabled ? $config->reviewSelectionMaximum : null);
		$link->setCreatedAt($now);
		$link->setUpdatedAt($now);
		try {
			$link = $this->atomic(function () use ($gallery, $link, $roots, $persist): PublicLink {
				$link = $this->links->insert($link);
				$this->rootRows->replace((int)$link->getId(), $roots);
				$this->reviews->synchronize($gallery, $link);
				if ($persist !== null) $persist((int)$link->getId());
				return $link;
			}, $this->db);
		} catch (\Throwable $exception) {
			$this->recovery->discard($share, $exception);
			if ($anchor !== null) $this->deleteAnchor($anchor, $exception);
			throw $exception;
		}
		// Projection failure must never undo an already committed link.
		return $this->present($gallery, $link);
	}

	/**
	 * Copies the client links of $source into $target with the same configuration
	 * but as inactive links: no native share, no password and no expiry. Event
	 * links belong to their recipients and are never copied.
	 */
	public function copyInactive(Gallery $source, Gallery $target): int {
		if ($source->getDeliveryMode() === 'event' || $target->getDeliveryMode() === 'event') return 0;
		$copied = 0;
		foreach ($this->links->findForGallery((int)$source->getId()) as $link) {
			if ($link->getIsPrimary() || !in_array($link->getStatus(), ['active', 'suspended', PublicLink::STATUS_INACTIVE], true)) continue;
			$now = $this->clock->getTime();
			$copy = new PublicLink();
			$copy->setGalleryId((int)$target->getId());
			$copy->setCoreShareId(null);
			$copy->setScopeAnchorId(null);
			$copy->setToken(PublicLink::INACTIVE_TOKEN_PREFIX . bin2hex(random_bytes(16)));
			$copy->setName($link->getName());
			$copy->setStatus(PublicLink::STATUS_INACTIVE);
			$copy->setIsPrimary(false);
			$copy->setPolicy($link->getPolicy());
			$copy->setFeedbackPolicyMode($link->getFeedbackPolicyMode());
			$copy->setPermissionsPolicyMode($link->getPermissionsPolicyMode());
			$copy->setNavigationPolicyMode($link->getNavigationPolicyMode());
			$copy->setStartPath($link->getStartPath());
			// Inactive links keep folder restrictions as paths; activation turns them into stable roots again.
			$copy->setAllowedRootList($this->scopes->isMultiRoot($link) ? $this->scopes->roots($link) : []);
			$copy->setScopeMode('legacy');
			$copy->setViewMode($link->getViewMode());
			$copy->setGroupDepth($link->getGroupDepth());
			$copy->setMinOwnerRating($link->getMinOwnerRating());
			$copy->setPublicLocale($link->getPublicLocale());
			$copy->setReviewEnabled($link->getReviewEnabled());
			$copy->setReviewDueDate(null);
			$copy->setReviewSelectionMin($link->getReviewSelectionMin());
			$copy->setReviewSelectionMax($link->getReviewSelectionMax());
			$copy->setCreatedAt($now);
			$copy->setUpdatedAt($now);
			$this->links->insert($copy);
			$copied++;
		}
		return $copied;
	}

	/**
	 * Gives an inactive link its native share. The configured link is replaced by
	 * a regular active link with a new token in one transaction.
	 *
	 * @return array<string, mixed>
	 */
	public function activate(Gallery $gallery, int $linkId, ?string $password, ?string $expiresAt): array {
		return $this->recovery->locked((int)$gallery->getId(), function () use ($gallery, $linkId, $password, $expiresAt): array {
			$gallery = $this->galleries->find((int)$gallery->getId());
			$link = $this->owned($gallery, $linkId);
			if ($link->getStatus() !== PublicLink::STATUS_INACTIVE) throw new \InvalidArgumentException('Only inactive links can be activated');
			$config = PublicLinkConfiguration::fromArray([
				...$this->inactiveConfiguration($link),
				'password' => $password === '' ? null : $password,
				'expiresAt' => $expiresAt,
			]);
			return $this->createLocked($gallery, $config, false, null, [], function () use ($link): void {
				$this->links->delete($link);
			});
		});
	}

	/** @return array<string, mixed> */
	private function updateInactive(Gallery $gallery, PublicLink $link, PublicLinkConfiguration $config): array {
		if ($gallery->getStatus() === 'archived' || $gallery->getArchivedAt() !== null) throw new \InvalidArgumentException('Archived galleries cannot change public links');
		if (in_array('inherit', [$config->feedbackPolicyMode, $config->permissionsPolicyMode, $config->navigationPolicyMode], true)) throw new \InvalidArgumentException('Only the standard primary link can inherit feedback permissions');
		if ($config->viewMode === 'recursive') $this->capabilities->assertFeature('recursiveGalleries');
		$config = $this->validateScope($gallery, $config);
		$link->setName($config->name);
		$link->setPolicy(json_encode($config->policy, JSON_THROW_ON_ERROR));
		$link->setFeedbackPolicyMode($config->feedbackPolicyMode ?? 'custom');
		$link->setPermissionsPolicyMode($config->permissionsPolicyMode ?? 'custom');
		$link->setNavigationPolicyMode($config->navigationPolicyMode ?? 'custom');
		$link->setStartPath($config->startPath);
		$link->setAllowedRootList($config->allowedRoots);
		$link->setViewMode($config->viewMode);
		$link->setGroupDepth($config->groupDepth);
		$link->setMinOwnerRating($config->minOwnerRating);
		$link->setPublicLocale($config->publicLocale);
		$link->setReviewEnabled($config->reviewEnabled);
		$link->setReviewDueDate($config->reviewEnabled ? $config->reviewDueDate : null);
		$link->setReviewSelectionMin($config->reviewEnabled ? $config->reviewSelectionMinimum : null);
		$link->setReviewSelectionMax($config->reviewEnabled ? $config->reviewSelectionMaximum : null);
		$link->setUpdatedAt($this->clock->getTime());
		return $this->present($gallery, $this->links->update($link));
	}

	/** @return array<string, mixed> */
	private function inactiveConfiguration(PublicLink $link): array {
		return [
			'name' => $link->getName(),
			'policy' => json_decode($link->getPolicy(), true, flags: JSON_THROW_ON_ERROR),
			'startPath' => $link->getStartPath(),
			'allowedRoots' => $link->allowedRootList(),
			'viewMode' => $link->getViewMode(),
			'groupDepth' => $link->getGroupDepth(),
			'minOwnerRating' => $link->getMinOwnerRating(),
			'publicLocale' => $link->getPublicLocale(),
			'reviewEnabled' => $link->getReviewEnabled(),
			'reviewDueDate' => $link->getReviewDueDate(),
			'reviewSelectionMinimum' => $link->getReviewSelectionMin(),
			'reviewSelectionMaximum' => $link->getReviewSelectionMax(),
			'feedbackPolicyMode' => $link->getFeedbackPolicyMode(),
			'permissionsPolicyMode' => $link->getPermissionsPolicyMode(),
			'navigationPolicyMode' => $link->getNavigationPolicyMode(),
		];
	}

	/** @return array<string, mixed> */
	public function update(Gallery $gallery, int $linkId, PublicLinkConfiguration $config, bool $recoverMissingShare = false): array {
		if ($gallery->getDeliveryMode() === 'event') throw new \InvalidArgumentException('Event links are managed by event delivery');
		return $this->updateInternal($gallery, $linkId, $config, recoverMissingShare: $recoverMissingShare);
	}

	/**
	 * Update an event-managed link while retaining its private-root classification.
	 * @param list<string> $groupRoots
	 * @return array<string, mixed>
	 */
	public function updateEvent(Gallery $gallery, int $linkId, PublicLinkConfiguration $config, string $privateRoot, array $groupRoots = [], bool $recoverMissingShare = false): array {
		if ($gallery->getDeliveryMode() !== 'event') throw new \InvalidArgumentException('Event link operation requires an event project');
		return $this->updateInternal($gallery, $linkId, $config, $privateRoot, $groupRoots, $recoverMissingShare);
	}

	/**
	 * @param list<string> $allowedRoots
	 * @param list<string> $groupRoots
	 * @return array<string, mixed>
	 * @param callable():void|null $persistRecipient
	 */
	public function updateEventRecipient(Gallery $gallery, int $linkId, string $name, array $allowedRoots, string $privateRoot, ?string $locale, ?string $password = null, array $groupRoots = [], bool $recoverMissingShare = false, ?string $expiresAt = null, ?callable $persistRecipient = null): array {
		return $this->recovery->locked((int)$gallery->getId(), fn (): array => $this->updateEventRecipientLocked($this->galleries->find((int)$gallery->getId()), $linkId, $name, $allowedRoots, $privateRoot, $locale, $password, $groupRoots, $recoverMissingShare, $expiresAt, $persistRecipient));
	}

	/** @param list<string> $allowedRoots
	 * @param list<string> $groupRoots
	 * @return array<string, mixed>
	 * @param callable():void|null $persistRecipient
	 */
	private function updateEventRecipientLocked(Gallery $gallery, int $linkId, string $name, array $allowedRoots, string $privateRoot, ?string $locale, ?string $password, array $groupRoots, bool $recoverMissingShare, ?string $expiresAt, ?callable $persistRecipient): array {
		if ($gallery->getDeliveryMode() !== 'event') throw new \InvalidArgumentException('Event link operation requires an event project');
		$link = $this->owned($gallery, $linkId);
		return $this->updateInternal($gallery, $linkId, $this->eventConfiguration($link, $name, $allowedRoots, $locale, $password, $recoverMissingShare, $expiresAt), $privateRoot, $groupRoots, $recoverMissingShare, $persistRecipient);
	}

	/** @return array{updated: int, skipped: int} */
	public function applyEventDownloadPolicy(Gallery $gallery, string $downloadScope): array {
		return $this->recovery->locked((int)$gallery->getId(), fn (): array => $this->applyEventDownloadPolicyLocked($this->galleries->find((int)$gallery->getId()), $downloadScope));
	}

	/** @return array{updated: int, skipped: int} */
	private function applyEventDownloadPolicyLocked(Gallery $gallery, string $downloadScope): array {
		if ($gallery->getDeliveryMode() !== 'event') throw new \InvalidArgumentException('Download policy application requires an event project');
		$scope = DownloadScope::tryFrom($downloadScope);
		if ($scope === null) throw new \InvalidArgumentException('Invalid event download scope');
		if ($scope !== DownloadScope::None) $this->capabilities->assertFeature('downloads');
		$settings = \OCA\ProofingGallery\Dto\GallerySettings::fromArray(json_decode($gallery->getSettings(), true, flags: JSON_THROW_ON_ERROR));
		if ($settings->delivery->downloadScope->restrict($scope) !== $scope) {
			throw new \InvalidArgumentException('The active-link policy cannot exceed the gallery download policy');
		}
		$updated = 0; $skipped = 0;
		foreach ($this->links->findForGallery($gallery->getId()) as $link) {
			if ($link->getIsPrimary() || $link->getStatus() !== 'active') { $skipped++; continue; }
			$policy = PublicLinkPolicy::fromArray(json_decode($link->getPolicy(), true, flags: JSON_THROW_ON_ERROR))->jsonSerialize();
			$policy['downloadScope'] = $scope->value;
			$policy = $this->policies->validate($policy);
			$share = $this->shareManager->getShareByToken($link->getToken());
			$snapshot = $this->shareSnapshot($share);
			try {
				$share->setHideDownload(!$scope->allowsIndividual());
				$this->shareManager->updateShare($share);
				$link->setPolicy(json_encode($policy, JSON_THROW_ON_ERROR));
				$link->setUpdatedAt($this->clock->getTime());
				$this->links->update($link);
			} catch (\Throwable $exception) {
				$this->compensateShare($share, $snapshot, $exception);
				throw $exception;
			}
			$updated++;
		}
		return compact('updated', 'skipped');
	}

	/**
	 * Create an event replacement link. The caller switches its recipient reference before revoking the old link.
	 * @param list<string> $allowedRoots
	 * @param list<string> $groupRoots
	 * @return array<string, mixed>
	 */
	public function createEventRecipientReplacement(Gallery $gallery, int $linkId, string $name, array $allowedRoots, string $privateRoot, ?string $locale, string $password, array $groupRoots = []): array {
		$old = $this->owned($gallery, $linkId);
		return $this->create($gallery, $this->eventConfiguration($old, $name, $allowedRoots, $locale, $password), true, $privateRoot, $groupRoots);
	}

	/** @param list<string> $groupRoots
	 * @return array<string, mixed>
	 * @param callable():void|null $persistRecipient
	 */
	private function updateInternal(Gallery $gallery, int $linkId, PublicLinkConfiguration $config, ?string $privateRoot = null, array $groupRoots = [], bool $recoverMissingShare = false, ?callable $persistRecipient = null): array {
		return $this->recovery->locked((int)$gallery->getId(), fn (): array => $this->updateLocked($this->galleries->find((int)$gallery->getId()), $linkId, $config, $privateRoot, $groupRoots, $recoverMissingShare, $persistRecipient));
	}

	/** @param list<string> $groupRoots
	 * @return array<string, mixed>
	 * @param callable():void|null $persistRecipient
	 */
	private function updateLocked(Gallery $gallery, int $linkId, PublicLinkConfiguration $config, ?string $privateRoot, array $groupRoots, bool $recoverMissingShare, ?callable $persistRecipient): array {
		$link = $this->owned($gallery, $linkId);
		if ($link->getStatus() === PublicLink::STATUS_INACTIVE) return $this->updateInactive($gallery, $link, $config);
		$config = $this->inheritance->configure($gallery, $link, $config);
		$repairingScope = $gallery->getDeliveryMode() !== 'event' && $link->getStatus() === 'suspended' && $link->getScopeMode() === 'empty';
		$this->assertLinkManagementAllowed($gallery, $config, false, $repairingScope);
		if (!$link->getIsPrimary()) $this->capabilities->assertFeature('multiplePublicLinks');
		if ($link->getStatus() !== 'active' && !$repairingScope) throw new \InvalidArgumentException('Revoked links cannot be edited');
		$config = $this->validateScope($gallery, $config);
		if ($repairingScope && $config->startPath === '' && $config->allowedRoots === []) throw new \InvalidArgumentException('Choose valid restricted folders before activating this link');
		$oldAnchor = $link->getScopeAnchorId() === null ? null : $this->anchors->resolve($gallery->getOwnerUid(), $link->getScopeAnchorId());
		$expectedNode = $this->targets->resolve($gallery, $link);
		$previousToken = $link->getToken();
		$recreated = false;
		try {
			$share = $this->recovery->resolve($gallery, $link, $previousToken, (int)$expectedNode->getId());
		} catch (\OCA\ProofingGallery\Exception\PublicShareMissingException $exception) {
			if (!$recoverMissingShare) throw $exception;
			if ($config->password === null) throw new \InvalidArgumentException('Choose a replacement password or no password');
			$share = $this->newShare($gallery);
			$recreated = true;
		}
		$snapshot = $recreated ? null : $this->shareSnapshot($share);
		$newAnchor = $config->allowedRoots === [] ? null : ($oldAnchor ?? $this->anchors->create($gallery->getOwnerUid()));
		try {
			$this->applyShare($share, $gallery, $config, $recreated, $newAnchor);
			$share = $recreated ? $this->recovery->create($share, $previousToken) : $this->shareManager->updateShare($share);
		} catch (\Throwable $exception) {
			if ($oldAnchor === null && $newAnchor !== null) $this->deleteAnchor($newAnchor, $exception);
			throw $exception;
		}
		$link->setName($config->name);
		if ($repairingScope) $link->setStatus('active');
		$link->setCoreShareId((int)$share->getId());
		$link->setToken($share->getToken());
		$link->setPolicy(json_encode($config->policy, JSON_THROW_ON_ERROR));
		$link->setFeedbackPolicyMode($config->feedbackPolicyMode ?? 'custom');
		$link->setPermissionsPolicyMode($config->permissionsPolicyMode ?? 'custom');
		$link->setNavigationPolicyMode($config->navigationPolicyMode ?? 'custom');
		$link->setStartPath($config->startPath);
		$link->setAllowedRootList($config->allowedRoots);
		$link->setScopeMode($config->allowedRoots === [] ? 'legacy' : 'nodes');
		$link->setScopeAnchorId($newAnchor?->getId());
		$link->setViewMode($config->viewMode);
		$link->setGroupDepth($config->groupDepth);
		$link->setMinOwnerRating($config->minOwnerRating);
		$link->setPublicLocale($config->publicLocale);
		$link->setReviewEnabled($config->reviewEnabled);
		$link->setReviewDueDate($config->reviewEnabled ? $config->reviewDueDate : null);
		$link->setReviewSelectionMin($config->reviewEnabled ? $config->reviewSelectionMinimum : null);
		$link->setReviewSelectionMax($config->reviewEnabled ? $config->reviewSelectionMaximum : null);
		$link->setUpdatedAt($this->clock->getTime());
		try {
			$link = $this->atomic(function () use ($gallery, $link, $config, $privateRoot, $groupRoots, $repairingScope, $persistRecipient): PublicLink {
				$link = $this->links->update($link);
				$this->rootRows->replace((int)$link->getId(), $this->stableRoots($gallery, $config->allowedRoots, $privateRoot, $groupRoots));
				$this->reviews->synchronize($gallery, $link);
				if ($persistRecipient !== null) $persistRecipient();
				if ($link->getIsPrimary() || ($repairingScope && $gallery->getStatus() === 'draft')) {
					if ($link->getIsPrimary()) $gallery->setShareToken($link->getToken());
					if ($repairingScope) $gallery->setStatus('published');
					$gallery->setUpdatedAt($this->clock->getTime());
					$gallery->setRevision($gallery->getRevision() + 1);
					$this->galleries->update($gallery);
				}
				return $link;
			}, $this->db);
		} catch (\Throwable $exception) {
			if ($recreated) {
				if (!$this->recovery->discard($share, $exception)) {
					try {
						$link->setStatus('suspended');
						$this->links->update($link);
					} catch (\Throwable $compensation) { $this->logCompensationFailure('register a disabled replacement public share', $compensation, $exception); }
				}
			} elseif ($snapshot !== null) $this->compensateShare($share, $snapshot, $exception);
			if ($oldAnchor === null && $newAnchor !== null) $this->deleteAnchor($newAnchor, $exception);
			throw $exception;
		}
		if ($oldAnchor !== null && $newAnchor === null) $this->deleteAnchor($oldAnchor);
		return [...$this->present($gallery, $link), 'recovery' => $recreated ? ($link->getToken() === $previousToken ? 'restored' : 'replaced') : null];
	}

	/** @param list<string> $allowedRoots */
	private function eventConfiguration(PublicLink $link, string $name, array $allowedRoots, ?string $locale, ?string $password, bool $recoverMissingShare = false, ?string $expiresAt = null): PublicLinkConfiguration {
		$gallery = $this->galleries->find($link->getGalleryId());
		$node = $this->targets->resolve($gallery, $link);
		$share = null;
		try { $share = $this->recovery->resolve($gallery, $link, $link->getToken(), (int)$node->getId()); }
		catch (\OCA\ProofingGallery\Exception\PublicShareMissingException $exception) { if (!$recoverMissingShare) throw $exception; }
		if ($recoverMissingShare && ($password === null || $expiresAt === null)) throw new \InvalidArgumentException('Choose a replacement password or no password, and an expiry or no expiry');
		return PublicLinkConfiguration::fromArray([
			'name' => $name, 'policy' => json_decode($link->getPolicy(), true, flags: JSON_THROW_ON_ERROR),
			'startPath' => '', 'allowedRoots' => $allowedRoots, 'viewMode' => 'folder', 'groupDepth' => $link->getGroupDepth(),
			'minOwnerRating' => $link->getMinOwnerRating(), 'publicLocale' => $locale, 'password' => $password,
			'expiresAt' => $recoverMissingShare ? $expiresAt : $share?->getExpirationDate()?->format('Y-m-d'), 'reviewEnabled' => $link->getReviewEnabled(), 'reviewDueDate' => $link->getReviewDueDate(),
			'reviewSelectionMinimum' => $link->getReviewSelectionMin(), 'reviewSelectionMaximum' => $link->getReviewSelectionMax(),
		]);
	}

	/** @return array<string, mixed> */
	public function makePrimary(Gallery $gallery, int $linkId): array {
		return $this->recovery->locked((int)$gallery->getId(), fn (): array => $this->makePrimaryLocked($this->galleries->find((int)$gallery->getId()), $linkId));
	}

	/** @return array<string, mixed> */
	private function makePrimaryLocked(Gallery $gallery, int $linkId): array {
		if ($gallery->getDeliveryMode() === 'event') throw new \InvalidArgumentException('The event master link cannot be replaced');
		$this->capabilities->assertCanPublish($gallery->getOwnerUid());
		$this->capabilities->assertFeature('multiplePublicLinks');
		$link = $this->owned($gallery, $linkId);
		if ($link->getStatus() !== 'active') throw new \InvalidArgumentException('Only active links can be primary');
		$link = $this->atomic(function () use ($gallery, $link): PublicLink {
			foreach ($this->links->findForGallery($gallery->getId()) as $previous) {
				if ($previous->getId() === $link->getId()) continue;
				if (!in_array('inherit', [$previous->getFeedbackPolicyMode(), $previous->getPermissionsPolicyMode(), $previous->getNavigationPolicyMode()], true)) continue;
				$settings = \OCA\ProofingGallery\Dto\GallerySettings::fromArray(json_decode($gallery->getSettings(), true, flags: JSON_THROW_ON_ERROR));
				$previous->setPolicy(json_encode($this->policies->forLink($settings, $previous), JSON_THROW_ON_ERROR));
				$navigation = $this->policies->navigation($settings, $previous);
				$previous->setViewMode($navigation['viewMode']);
				$previous->setGroupDepth($navigation['groupDepth']);
				$previous->setFeedbackPolicyMode('custom');
				$previous->setPermissionsPolicyMode('custom');
				$previous->setNavigationPolicyMode('custom');
				$this->links->update($previous);
			}
			$this->links->clearPrimary($gallery->getId());
			$link->setIsPrimary(true);
			$link->setUpdatedAt($this->clock->getTime());
			$link = $this->links->update($link);
			$gallery->setShareToken($link->getToken());
			$gallery->setUpdatedAt($this->clock->getTime());
			$gallery->setRevision($gallery->getRevision() + 1);
			$this->galleries->update($gallery);
			return $link;
		}, $this->db);
		return $this->present($gallery, $link);
	}

	/** @return array<string, mixed> */
	public function revoke(Gallery $gallery, int $linkId, string $actorUid): array {
		return $this->recovery->locked((int)$gallery->getId(), fn (): array => $this->revokeLocked($this->galleries->find((int)$gallery->getId()), $linkId, $actorUid));
	}

	/** @return array<string, mixed> */
	private function revokeLocked(Gallery $gallery, int $linkId, string $actorUid): array {
		$link = $this->owned($gallery, $linkId);
		if ($link->getIsPrimary()) throw new \InvalidArgumentException('Use the legacy revoke action for the primary link');
		if ($link->getStatus() === PublicLink::STATUS_INACTIVE) {
			// It never had a native share, so nothing public has to be withdrawn.
			$link->setStatus('revoked');
			$link->setRevokedAt($this->clock->getTime());
			$link->setUpdatedAt($this->clock->getTime());
			return $this->present($gallery, $this->links->update($link));
		}
		if (in_array($link->getStatus(), ['active', 'suspended'], true)) {
			try {
				$this->recovery->revoke($gallery, $link);
			} catch (ShareNotFound) {
				// An already absent native share is safe to finalize as revoked locally.
			}
			$this->audit->record($link, 'revoke', actorUid: $actorUid);
			$link->setStatus('revoked');
			if ($link->getScopeAnchorId() !== null) {
				$this->deleteAnchor($this->anchors->resolve($gallery->getOwnerUid(), $link->getScopeAnchorId()));
				$link->setScopeAnchorId(null);
			}
			$link->setRevokedAt($this->clock->getTime());
			$link->setUpdatedAt($this->clock->getTime());
			$link = $this->links->update($link);
		}
		return $this->present($gallery, $link);
	}

	/**
	 * @param list<PublicLink> $links
	 * @return array<int, string>
	 */
	private function expirations(array $links): array {
		$ids = array_values(array_filter(array_map(static fn (PublicLink $link): ?int => $link->getCoreShareId(), $links), static fn (?int $id): bool => $id !== null));
		return $this->links->shareExpirations($ids);
	}

	/**
	 * @param list<PublicLink> $links
	 * @return array<int, true>
	 */
	private function passwordProtected(array $links): array {
		$ids = array_values(array_filter(array_map(static fn (PublicLink $link): ?int => $link->getCoreShareId(), $links), static fn (?int $id): bool => $id !== null));
		return $this->links->passwordProtectedShares($ids);
	}

	/**
	 * @param list<PublicLink> $links
	 * @return array<int, true>
	 */
	private function existingShares(array $links): array {
		$ids = array_values(array_filter(array_map(static fn (PublicLink $link): ?int => $link->getCoreShareId(), $links), static fn (?int $id): bool => $id !== null));
		return $this->links->existingShares($ids);
	}

	/**
	 * @param array<int, string>|null $expirations
	 * @param array<int, true>|null $protected
	 * @param array<int, true>|null $existing
	 * @return array<string, mixed>
	 */
	private function present(Gallery $gallery, PublicLink $link, ?array $expirations = null, ?array $protected = null, ?array $existing = null): array {
		$domain = $this->customDomains->activeLink((int)$link->getId());
		$expiration = ($expirations ?? $this->expirations([$link]))[$link->getCoreShareId()] ?? null;
		$timestamp = $expiration === null ? false : strtotime($expiration);
		return [
			...$link->jsonSerialize(),
			'expiresAt' => $expiration === null ? null : substr($expiration, 0, 10),
			'expired' => $timestamp !== false && $timestamp <= $this->clock->getTime(),
			'passwordProtected' => isset(($protected ?? $this->passwordProtected([$link]))[(int)$link->getCoreShareId()]),
			...$this->policies->navigation(\OCA\ProofingGallery\Dto\GallerySettings::fromArray(json_decode($gallery->getSettings(), true, flags: JSON_THROW_ON_ERROR)), $link),
			'policy' => $this->policies->forLink(\OCA\ProofingGallery\Dto\GallerySettings::fromArray(json_decode($gallery->getSettings(), true, flags: JSON_THROW_ON_ERROR)), $link)->jsonSerialize(),
			// An inactive link keeps only its own restrictions, not the start folder a native scope reports.
			'allowedRoots' => $link->getStatus() === PublicLink::STATUS_INACTIVE ? $link->allowedRootList() : $this->scopes->roots($link),
			'url' => $link->getStatus() === PublicLink::STATUS_INACTIVE ? null : ($domain !== null && $domain['status'] === 'verified'
				? 'https://' . $domain['domain'] . '/'
				: $this->urls->linkToRouteAbsolute('files_sharing.sharecontroller.showShare', ['token' => $link->getToken()])),
			'customDomain' => $domain === null ? null : [
				'id' => (int)$domain['id'], 'domain' => (string)$domain['domain'], 'status' => (string)$domain['status'],
				'verificationName' => '_proofing-gallery.' . $domain['domain'], 'verificationValue' => (string)$domain['verification_token'],
			],
			'review' => $this->reviews->publicState($gallery, $link),
			'scopeHealth' => $this->scopes->health($link),
			'shareMissing' => $link->getStatus() === 'active' && $link->getCoreShareId() !== null
				&& !isset(($existing ?? $this->existingShares([$link]))[(int)$link->getCoreShareId()]),
		];
	}

	/** @param list<string> $sharedRoots */
	public function configureEventPrimary(Gallery $gallery, array $sharedRoots): void {
		$this->recovery->locked((int)$gallery->getId(), function () use ($gallery, $sharedRoots): void {
			$this->configureEventPrimaryLocked($this->galleries->find((int)$gallery->getId()), $sharedRoots);
		});
	}

	/** @param list<string> $sharedRoots */
	private function configureEventPrimaryLocked(Gallery $gallery, array $sharedRoots): void {
		if ($gallery->getDeliveryMode() !== 'event' || $gallery->getShareToken() === null) return;
		$link = $this->links->findPrimary((int)$gallery->getId());
		// New event projects use a deliberately empty technical base share. Existing
		// event links with a visible scope remain compatible and keep being updated.
		if ($link->getScopeMode() === 'empty' && $link->allowedRootList() === []) return;
		$config = $this->validateScope($gallery, PublicLinkConfiguration::fromArray([
			'name' => 'Primary link', 'policy' => $this->policies->presets()['presentation'],
			'allowedRoots' => $sharedRoots, 'startPath' => '', 'viewMode' => 'folder', 'groupDepth' => 1,
		]));
		$share = $this->shareManager->getShareByToken($link->getToken());
		$oldAnchor = $link->getScopeAnchorId() === null ? null : $this->anchors->resolve($gallery->getOwnerUid(), $link->getScopeAnchorId());
		$anchor = $oldAnchor ?? $this->anchors->create($gallery->getOwnerUid());
		$snapshot = $this->shareSnapshot($share);
		try {
			$share->setNode($anchor);
			$this->shareManager->updateShare($share);
			$link->setScopeAnchorId($anchor->getId());
			$link->setStartPath('');
			$link->setAllowedRootList($config->allowedRoots);
			$link->setScopeMode($config->allowedRoots === [] ? 'empty' : 'nodes');
			$link->setViewMode('folder');
			$link->setGroupDepth(1);
			$link->setUpdatedAt($this->clock->getTime());
			$this->links->update($link);
			$this->rootRows->replace((int)$link->getId(), $this->stableRoots($gallery, $config->allowedRoots));
		} catch (\Throwable $exception) {
			$this->compensateShare($share, $snapshot, $exception);
			if ($oldAnchor === null) $this->deleteAnchor($anchor, $exception);
			throw $exception;
		}
	}

	public function assertEventCapacity(Gallery $gallery, int $additional, int $reserved = 0): void {
		if ($additional < 1 || $this->links->countUsableForGallery((int)$gallery->getId()) + $reserved + $additional > $this->instancePolicies->get('maxEventPublicLinks')) {
			throw new \InvalidArgumentException('The event does not have enough public link capacity');
		}
	}

	public function eventCapacity(Gallery $gallery): int {
		if ($gallery->getDeliveryMode() !== 'event') return 0;
		return max(0, $this->instancePolicies->get('maxEventPublicLinks') - $this->links->countUsableForGallery((int)$gallery->getId()));
	}

	/**
	 * @param list<string> $paths
	 * @param list<string> $groupRoots
	 * @return list<array{folder: Folder, path: string, role: string}>
	 */
	private function stableRoots(Gallery $gallery, array $paths, ?string $privateRoot = null, array $groupRoots = []): array {
		$root = $this->folders->resolveFolder($gallery->getOwnerUid(), $gallery->getFolderId());
		$result = [];
		foreach ($paths as $path) {
			$node = $root->get($path);
			if (!$node instanceof Folder || !$root->isSubNode($node)) throw new \InvalidArgumentException('Allowed event folder not found');
			$role = $path === $privateRoot ? 'private' : (in_array($path, $groupRoots, true) ? 'group' : 'shared');
			$result[] = ['folder' => $node, 'path' => $path, 'role' => $role];
		}
		return $result;
	}

	private function owned(Gallery $gallery, int $linkId): PublicLink {
		try { $link = $this->links->find($linkId); } catch (DoesNotExistException) { throw new \InvalidArgumentException('Public link not found'); }
		if ($link->getGalleryId() !== $gallery->getId()) throw new \InvalidArgumentException('Public link not found');
		return $link;
	}

	private function validateScope(Gallery $gallery, PublicLinkConfiguration $config): PublicLinkConfiguration {
		$startPath = $this->scopes->normalize($config->startPath);
		$root = $this->folders->resolveFolder($gallery->getOwnerUid(), $gallery->getFolderId());
		$allowedRoots = [];
		foreach ($config->allowedRoots as $candidate) {
			$path = $this->scopes->normalize($candidate);
			if ($path === '') throw new \InvalidArgumentException('Event delivery roots cannot expose the gallery root');
			$node = $root->get($path);
			if (!$node instanceof Folder || !$root->isSubNode($node)) throw new \InvalidArgumentException('Allowed event folder not found');
			$allowedRoots[] = $path;
		}
		$allowedRoots = array_values(array_unique($allowedRoots));
		foreach ($allowedRoots as $index => $candidate) {
			foreach (array_slice($allowedRoots, $index + 1) as $other) {
				if (str_starts_with($candidate . '/', $other . '/') || str_starts_with($other . '/', $candidate . '/')) {
					throw new \InvalidArgumentException('Allowed event folders cannot contain one another');
				}
			}
		}
		if ($allowedRoots !== [] && $config->viewMode !== 'folder') throw new \InvalidArgumentException('Multi-folder links use folder view');
		if ($startPath !== '') {
			$node = $root->get($startPath);
			if (!$node instanceof Folder || !$root->isSubNode($node)) throw new \InvalidArgumentException('Public link start folder not found');
		}
		return $config->withScope($allowedRoots === [] ? $startPath : '', $allowedRoots);
	}

	private function assertLinkManagementAllowed(Gallery $gallery, PublicLinkConfiguration $config, bool $creating, bool $repairingScope = false): void {
		$this->capabilities->assertCanPublish($gallery->getOwnerUid());
		if ($creating) $this->capabilities->assertFeature('multiplePublicLinks');
		if ($config->viewMode === 'recursive') $this->capabilities->assertFeature('recursiveGalleries');
		if ((!$repairingScope && $gallery->getStatus() !== \OCA\ProofingGallery\Domain\GalleryStatus::Published->value) || $gallery->getStatus() === 'archived'
			|| $gallery->getArchivedAt() !== null) {
			throw new \InvalidArgumentException('Only published galleries can manage active public links');
		}
		$this->readiness->assertPublishable($gallery);
	}

	private function newShare(Gallery $gallery): IShare {
		$share = $this->shareManager->newShare();
		$share->setShareType(IShare::TYPE_LINK);
		$share->setNode($this->folders->resolveFolder($gallery->getOwnerUid(), $gallery->getFolderId()));
		$share->setSharedBy($gallery->getOwnerUid());
		$share->setShareOwner($gallery->getOwnerUid());
		return $share;
	}

	private function applyShare(IShare $share, Gallery $gallery, PublicLinkConfiguration $config, bool $creating, ?Folder $anchor = null): void {
		$root = $this->folders->resolveFolder($gallery->getOwnerUid(), $gallery->getFolderId());
		if ($config->allowedRoots !== [] && $anchor === null) throw new \LogicException('Multi-folder links require a native share anchor');
		$share->setNode($config->allowedRoots !== [] ? $anchor : ($config->startPath === '' ? $root : $root->get($config->startPath)));
		$share->setLabel($this->recovery->label($gallery, $config->name));
		$share->setPermissions(Constants::PERMISSION_READ);
		$settings = \OCA\ProofingGallery\Dto\GallerySettings::fromArray(json_decode($gallery->getSettings(), true, flags: JSON_THROW_ON_ERROR));
		$share->setHideDownload(!($this->capabilities->feature('downloads') && $this->policies->effectiveDownloadScope($settings, $config->policy)->allowsIndividual()));
		if ($creating || $config->password !== null) $share->setPassword($config->password === '' ? null : $config->password);
		$share->setExpirationDate($config->expiresAt);
	}

	/** @return array{node: \OCP\Files\Node, label: string, permissions: int, hideDownload: bool, password: ?string, expiration: ?DateTime} */
	private function shareSnapshot(IShare $share): array {
		return [
			'node' => $share->getNode(),
			'label' => (string)$share->getLabel(),
			'permissions' => (int)$share->getPermissions(),
			'hideDownload' => $share->getHideDownload(),
			'password' => $share->getPassword(),
			'expiration' => $share->getExpirationDate(),
		];
	}

	/** @param array{node: \OCP\Files\Node, label: string, permissions: int, hideDownload: bool, password: ?string, expiration: ?DateTime} $snapshot */
	private function compensateShare(IShare $share, array $snapshot, \Throwable $original): void {
		try {
			$share->setNode($snapshot['node']);
			$share->setLabel($snapshot['label']);
			$share->setPermissions($snapshot['permissions']);
			$share->setHideDownload($snapshot['hideDownload']);
			$share->setPassword($snapshot['password']);
			$share->setExpirationDate($snapshot['expiration']);
			$this->shareManager->updateShare($share);
		} catch (\Throwable $compensation) {
			$this->logCompensationFailure('restore a public share', $compensation, $original);
		}
	}

	private function logCompensationFailure(string $action, \Throwable $compensation, \Throwable $original): void {
		$this->logger->error('Failed to ' . $action . ' after app persistence failed', [
			'app' => Application::APP_ID,
			'exception' => $compensation,
			'originalException' => $original,
		]);
	}

	private function deleteAnchor(Folder $anchor, ?\Throwable $original = null): void {
		try {
			$this->anchors->delete($anchor);
		} catch (\Throwable $exception) {
			$this->logger->error('Failed to delete an unused public link anchor', [
				'app' => Application::APP_ID,
				'exception' => $exception,
				'originalException' => $original,
			]);
		}
	}
}
