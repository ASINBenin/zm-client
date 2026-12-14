<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Entity;

use Doctrine\ORM\Mapping as ORM;
use Monarc\Core\Entity\Traits\CreateEntityTrait;

/**
 * Validation par l'administrateur de campagne : l'entité ne peut plus modifier les valeurs validées.
 *
 * @ORM\Table(name="campaign_validations", uniqueConstraints={
 *     @ORM\UniqueConstraint(name="anr_target", columns={"anr_id", "target_type", "target_id"})
 * })
 * @ORM\Entity
 * @ORM\HasLifecycleCallbacks()
 */
class CampaignValidation
{
    use CreateEntityTrait;

    public const INFORMATION_RISK = AnrHistory::INFORMATION_RISK;
    public const OPERATIONAL_RISK = AnrHistory::OPERATIONAL_RISK;
    public const INSTANCE_IMPACTS = 3;

    /**
     * @ORM\Column(name="id", type="integer", nullable=false)
     * @ORM\Id
     * @ORM\GeneratedValue(strategy="IDENTITY")
     */
    protected ?int $id = null;

    /**
     * @ORM\ManyToOne(targetEntity="Anr")
     * @ORM\JoinColumn(name="anr_id", referencedColumnName="id", nullable=false, onDelete="CASCADE")
     */
    protected Anr $anr;

    /**
     * @ORM\Column(name="target_type", type="smallint", options={"unsigned": true})
     */
    protected int $targetType;

    /**
     * @ORM\Column(name="target_id", type="integer", options={"unsigned": true})
     */
    protected int $targetId;

    /**
     * @ORM\Column(name="validated_by", type="string", length=255)
     */
    protected string $validatedBy;

    public function setAnr(Anr $anr): self
    {
        $this->anr = $anr;

        return $this;
    }

    public function setTarget(int $targetType, int $targetId): self
    {
        $this->targetType = $targetType;
        $this->targetId = $targetId;

        return $this;
    }

    public function getTargetType(): int
    {
        return $this->targetType;
    }

    public function getTargetId(): int
    {
        return $this->targetId;
    }

    public function getValidatedBy(): string
    {
        return $this->validatedBy;
    }

    public function setValidatedBy(string $validatedBy): self
    {
        $this->validatedBy = $validatedBy;

        return $this;
    }
}
