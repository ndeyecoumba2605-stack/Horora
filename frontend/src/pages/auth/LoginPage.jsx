import React, { useState } from 'react';
import { useAuth } from '../../context/AuthContext';

export default function LoginPage({ onSuccess }) {
  const { login } = useAuth();

  const [email, setEmail] = useState('');
  const [motDePasse, setMotDePasse] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [errorMessage, setErrorMessage] = useState('');

  async function handleSubmit(e) {
    e.preventDefault();
    setErrorMessage('');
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
      } else {
        setErrorMessage(err.message || 'Impossible de se connecter.');
      }
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <div>
      <h1>Connexion</h1>

      {errorMessage && <div role="alert">{errorMessage}</div>}

      <form onSubmit={handleSubmit}>
        <div>
          <label htmlFor="email">E-mail</label>
          <input
            id="email"
            name="email"
            type="email"
            required
            value={email}
            onChange={(e) => setEmail(e.target.value)}
          />
        </div>

        <div>
          <label htmlFor="mot_de_passe">Mot de passe</label>
          <input
            id="mot_de_passe"
            name="mot_de_passe"
            type="password"
            required
            value={motDePasse}
            onChange={(e) => setMotDePasse(e.target.value)}
          />
        </div>

        <button type="submit" disabled={submitting}>
          {submitting ? 'Connexion...' : 'Se connecter'}
        </button>
      </form>
    </div>
  );
}