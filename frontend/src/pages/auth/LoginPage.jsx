import React, { useState } from 'react';
import { useAuth } from '../../context/AuthContext';
import HororaLogo from '../../components/HororaLogo';
import {
  ArabesqueCorner,
  CampusSilhouette,
  HeroSwoosh,
  PanelCurve,
} from '../../components/LoginDecor';
import {
  CapIcon,
  EyeIcon,
  EyeOffIcon,
  LockIcon,
  LoginIcon,
  TorchIcon,
  UserIcon,
  UsersIcon,
} from '../../components/icons';
import muralUrl from '../../assets/uam-mural.jpg';
import './LoginPage.css';

export default function LoginPage({ onSuccess }) {
  const { login } = useAuth();

  const [email, setEmail] = useState('');
  const [motDePasse, setMotDePasse] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [errorMessage, setErrorMessage] = useState('');
  const [infoMessage, setInfoMessage] = useState('');

  async function handleSubmit(e) {
    e.preventDefault();
    setErrorMessage('');
    setInfoMessage('');
    setSubmitting(true);

    try {
      const authenticatedUser = await login({
        email: email.trim(),
        motDePasse,
      });

      if (onSuccess) {
        onSuccess(authenticatedUser);
      }
    } catch (err) {
      if (err.errors) {
        const firstError = Object.values(err.errors).flat()[0];
        setErrorMessage(firstError || err.message);
      } else if (err.status === 401) {
        setErrorMessage('Email ou mot de passe incorrect.');
      } else if (err.status === 403) {
        setErrorMessage("Ce compte est désactivé. Contactez l'administration.");
      } else {
        setErrorMessage(err.message || 'Impossible de se connecter.');
      }
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <main className="login">
      {/* Colonne gauche : photo + slogan + valeurs */}
      <section
        className="login__hero"
        style={{ backgroundImage: `url(${muralUrl})` }}
        aria-label="Université Amadou Mahtar Mbow"
      >
        <div className="login__hero-overlay" />
        <HeroSwoosh />

        <div className="login__hero-top">
          <p className="login__univ">Université Amadou Mahtar Mbow</p>
          <span className="login__bar" />
          <h2 className="login__slogan">
            Transmettre le savoir,
            <br />
            Construire <em>l&apos;avenir</em>
          </h2>
        </div>

        <ul className="login__values">
          <li><CapIcon /> Excellence</li>
          <li><UsersIcon /> Savoir</li>
          <li><TorchIcon /> Engagement</li>
        </ul>
      </section>

      {/* Colonne droite : formulaire */}
      <section className="login__panel">
        <PanelCurve />
        <ArabesqueCorner />
        <CampusSilhouette />

        <div className="login__content">
          <div className="login__brand">
            <HororaLogo />
            <p className="login__brand-univ">Université Amadou Mahtar Mbow</p>
            <p className="login__brand-sub">PLATEFORME DE GESTION UNIVERSITAIRE</p>
            <span className="login__sep"><i /><i /></span>
          </div>

          <div className="login__card">
            <div className="login__card-head">
              <CapIcon width={30} height={30} className="login__cap" />
              <h1>
                Bienvenue sur <span>HORORA</span>
              </h1>
              <p>Connectez-vous pour accéder à votre espace</p>
            </div>

            {errorMessage && (
              <div className="login__alert login__alert--error" role="alert">
                {errorMessage}
              </div>
            )}
            {infoMessage && (
              <div className="login__alert login__alert--info" role="status">
                {infoMessage}
              </div>
            )}

            <form onSubmit={handleSubmit}>
              <label className="login__field">
                <UserIcon />
                <input
                  id="email"
                  name="email"
                  type="email"
                  autoComplete="username"
                  placeholder="Adresse e-mail"
                  required
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                />
              </label>

              <label className="login__field">
                <LockIcon />
                <input
                  id="mot_de_passe"
                  name="mot_de_passe"
                  type={showPassword ? 'text' : 'password'}
                  autoComplete="current-password"
                  placeholder="Mot de passe"
                  required
                  value={motDePasse}
                  onChange={(e) => setMotDePasse(e.target.value)}
                />
                <button
                  type="button"
                  className="login__eye"
                  onClick={() => setShowPassword((v) => !v)}
                  aria-label={showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}
                >
                  {showPassword ? <EyeOffIcon /> : <EyeIcon />}
                </button>
              </label>

              <button
                type="button"
                className="login__forgot"
                onClick={() =>
                  setInfoMessage(
                    "Pour réinitialiser votre mot de passe, contactez l'administrateur de la plateforme."
                  )
                }
              >
                Mot de passe oublié ?
              </button>

              <button type="submit" className="login__submit" disabled={submitting}>
                <LoginIcon />
                {submitting ? 'Connexion...' : 'Se connecter'}
              </button>
            </form>
          </div>
        </div>
      </section>
    </main>
  );
}