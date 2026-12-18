import React from 'react';
import { Route, Routes } from 'react-router-dom';
import { AuthProvider } from './context/AuthContext';
import { ToastProvider } from './components/ui/Toast';
import { MESSAGERIE_ROLES, NOTIFICATION_ROLES } from './config/roles';
import { RedirectIfAuthenticated, RequireAuth, RequireRole, RoleHomeRedirect } from './routes/guards';
import AppLayout from './layouts/AppLayout';
import LoginPage from './pages/auth/LoginPage';

import NotificationsPage from './pages/common/NotificationsPage';
import MessageriePage from './pages/common/MessageriePage';
import PropositionsPage from './pages/common/PropositionsPage';
import ProfilPage from './pages/common/ProfilPage';
import NotFoundPage from './pages/common/NotFoundPage';
import AccessDeniedPage from './pages/common/AccessDeniedPage';

import EtudiantDashboard from './pages/etudiant/EtudiantDashboard';
import EtudiantEmploiDuTemps from './pages/etudiant/EtudiantEmploiDuTemps';
import EtudiantSalles from './pages/etudiant/EtudiantSalles';

import EnseignantDashboard from './pages/enseignant/EnseignantDashboard';
import EnseignantEmploiDuTemps from './pages/enseignant/EnseignantEmploiDuTemps';
import EnseignantDisponibilites from './pages/enseignant/EnseignantDisponibilites';
import EnseignantDemandes from './pages/enseignant/EnseignantDemandes';
import EnseignantModules from './pages/enseignant/EnseignantModules';

import ResponsableDashboard from './pages/responsable/ResponsableDashboard';
import ResponsableEmploiDuTemps from './pages/responsable/ResponsableEmploiDuTemps';
import ResponsableModules from './pages/responsable/ResponsableModules';
import ResponsableDisponibilites from './pages/responsable/ResponsableDisponibilites';
import ResponsableDemandes from './pages/responsable/ResponsableDemandes';
import ResponsableGroupes from './pages/responsable/ResponsableGroupes';
import ResponsableReconduire from './pages/responsable/ResponsableReconduire';
import ResponsableEtudiants from './pages/responsable/ResponsableEtudiants';
import SallesLibresPage from './pages/shared/SallesLibresPage';

import ScolariteTempsReel from './pages/scolarite/ScolariteTempsReel';
import ScolariteSalles from './pages/scolarite/ScolariteSalles';
import ScolariteHistorique from './pages/scolarite/ScolariteHistorique';

import AdminDashboard from './pages/admin/AdminDashboard';
import AdminUtilisateurs from './pages/admin/AdminUtilisateurs';
import AdminSalles from './pages/admin/AdminSalles';
import AdminReferentiel from './pages/admin/AdminReferentiel';
import AdminStatistiques from './pages/admin/AdminStatistiques';
import AdminCalendrier from './pages/admin/AdminCalendrier';
import AdminImport from './pages/admin/AdminImport';

export default function App() {
  return (
    <AuthProvider>
      <ToastProvider>
        <Routes>
          {/* Connexion : après login, chacun est envoyé vers SON espace */}
          <Route
            path="/login"
            element={
              <RedirectIfAuthenticated>
                <LoginPage />
              </RedirectIfAuthenticated>
            }
          />

          {/* Tout le reste exige d'être connecté */}
          <Route element={<RequireAuth />}>
            <Route element={<AppLayout />}>
              <Route index element={<RoleHomeRedirect />} />

              {/* ESPACE ÉTUDIANT — rôle ETUDIANT uniquement */}
              <Route path="etudiant" element={<RequireRole roles={['ETUDIANT']} />}>
                <Route index element={<EtudiantDashboard />} />
                <Route path="emploi-du-temps" element={<EtudiantEmploiDuTemps />} />
                <Route path="salles" element={<EtudiantSalles />} />
              </Route>

              {/* ESPACE ENSEIGNANT — rôle ENSEIGNANT uniquement */}
              <Route path="enseignant" element={<RequireRole roles={['ENSEIGNANT']} />}>
                <Route index element={<EnseignantDashboard />} />
                <Route path="emploi-du-temps" element={<EnseignantEmploiDuTemps />} />
                <Route path="disponibilites" element={<EnseignantDisponibilites />} />
                <Route path="demandes" element={<EnseignantDemandes />} />
                <Route path="propositions" element={<PropositionsPage />} />
                <Route path="modules" element={<EnseignantModules />} />
              </Route>

              {/* ESPACE RESPONSABLE DE FILIÈRE — rôle RESPONSABLE uniquement */}
              <Route path="responsable" element={<RequireRole roles={['RESPONSABLE']} />}>
                <Route index element={<ResponsableDashboard />} />
                <Route path="emploi-du-temps" element={<ResponsableEmploiDuTemps />} />
                <Route path="reconduire" element={<ResponsableReconduire />} />
                <Route path="modules" element={<ResponsableModules />} />
                <Route path="disponibilites" element={<ResponsableDisponibilites />} />
                <Route path="salles" element={<SallesLibresPage />} />
                <Route path="demandes" element={<ResponsableDemandes />} />
                <Route path="groupes" element={<ResponsableGroupes />} />
                <Route path="etudiants" element={<ResponsableEtudiants />} />
                <Route path="propositions" element={<PropositionsPage />} />
              </Route>

              {/* ESPACE SCOLARITÉ — rôle SCOLARITE uniquement */}
              <Route path="scolarite" element={<RequireRole roles={['SCOLARITE']} />}>
                <Route index element={<ScolariteTempsReel />} />
                <Route path="salles" element={<ScolariteSalles />} />
                <Route path="historique" element={<ScolariteHistorique />} />
              </Route>

              {/* ESPACE ADMINISTRATION — rôle ADMINISTRATEUR uniquement */}
              <Route path="admin" element={<RequireRole roles={['ADMINISTRATEUR']} />}>
                <Route index element={<AdminDashboard />} />
                <Route path="utilisateurs" element={<AdminUtilisateurs />} />
                <Route path="salles" element={<AdminSalles />} />
                <Route path="referentiel" element={<AdminReferentiel />} />
                <Route path="statistiques" element={<AdminStatistiques />} />
                <Route path="calendrier" element={<AdminCalendrier />} />
                <Route path="import" element={<AdminImport />} />
              </Route>

              {/* Pages communes */}
              <Route element={<RequireRole roles={NOTIFICATION_ROLES} />}>
                <Route path="notifications" element={<NotificationsPage />} />
              </Route>
              <Route element={<RequireRole roles={MESSAGERIE_ROLES} />}>
                <Route path="messagerie" element={<MessageriePage />} />
              </Route>
              <Route path="profil" element={<ProfilPage />} />
              <Route path="acces-refuse" element={<AccessDeniedPage />} />
              <Route path="*" element={<NotFoundPage />} />
            </Route>
          </Route>
        </Routes>
      </ToastProvider>
    </AuthProvider>
  );
}