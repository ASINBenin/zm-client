<?php declare(strict_types=1);

namespace Monarc\FrontOffice\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Lien de connexion d'un relecteur déjà utilisé, gardé jusqu'à son expiration pour qu'il ne serve qu'une fois.
 *
 * @ORM\Table(name="reviewer_login_nonces")
 * @ORM\Entity
 */
class ReviewerLoginNonce
{
    /**
     * @ORM\Column(name="nonce", type="string", length=64)
     * @ORM\Id
     */
    protected string $nonce;

    /**
     * @ORM\Column(name="expires_at", type="integer")
     */
    protected int $expiresAt;

    public function __construct(string $nonce, int $expiresAt)
    {
        $this->nonce = $nonce;
        $this->expiresAt = $expiresAt;
    }
}
