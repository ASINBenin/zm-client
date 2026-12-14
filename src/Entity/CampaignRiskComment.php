<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Entity;

use DateTime;
use Doctrine\ORM\Mapping as ORM;
use Monarc\Core\Entity\Traits\CreateEntityTrait;

/**
 * Message échangé entre l'administrateur de campagne et l'entité sur un risque de l'analyse de campagne.
 *
 * @ORM\Table(name="campaign_risk_comments", indexes={@ORM\Index(name="anr_risk", columns={"anr_id", "risk_type", "risk_id"})})
 * @ORM\Entity
 * @ORM\HasLifecycleCallbacks()
 */
class CampaignRiskComment
{
    use CreateEntityTrait;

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
     * AnrHistory::INFORMATION_RISK ou AnrHistory::OPERATIONAL_RISK.
     *
     * @ORM\Column(name="risk_type", type="smallint", options={"unsigned": true})
     */
    protected int $riskType;

    /**
     * @ORM\Column(name="risk_id", type="integer", options={"unsigned": true})
     */
    protected int $riskId;

    /**
     * @ORM\Column(name="content", type="text")
     */
    protected string $content;

    /**
     * @ORM\Column(name="author_name", type="string", length=255)
     */
    protected string $authorName;

    /**
     * @ORM\Column(name="from_campaign_admin", type="boolean")
     */
    protected bool $fromCampaignAdmin = false;

    /**
     * @ORM\Column(name="resolved_at", type="datetime", nullable=true)
     */
    protected ?DateTime $resolvedAt = null;

    /**
     * @ORM\Column(name="resolved_by", type="string", length=255, nullable=true)
     */
    protected ?string $resolvedBy = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setAnr(Anr $anr): self
    {
        $this->anr = $anr;

        return $this;
    }

    public function setRisk(int $riskType, int $riskId): self
    {
        $this->riskType = $riskType;
        $this->riskId = $riskId;

        return $this;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function setContent(string $content): self
    {
        $this->content = $content;

        return $this;
    }

    public function getAuthorName(): string
    {
        return $this->authorName;
    }

    public function setAuthorName(string $authorName): self
    {
        $this->authorName = $authorName;

        return $this;
    }

    public function isFromCampaignAdmin(): bool
    {
        return $this->fromCampaignAdmin;
    }

    public function setFromCampaignAdmin(bool $fromCampaignAdmin): self
    {
        $this->fromCampaignAdmin = $fromCampaignAdmin;

        return $this;
    }

    public function getResolvedAt(): ?DateTime
    {
        return $this->resolvedAt;
    }

    public function getResolvedBy(): ?string
    {
        return $this->resolvedBy;
    }

    public function resolve(string $resolvedBy): self
    {
        $this->resolvedAt = new DateTime();
        $this->resolvedBy = $resolvedBy;

        return $this;
    }
}
