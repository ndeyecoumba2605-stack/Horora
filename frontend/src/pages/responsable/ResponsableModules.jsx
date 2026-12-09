import React from 'react';
import { PageHeader } from '../../components/ui/States';
import ModulesParFiliere from '../shared/ModulesParFiliere';

export default function ResponsableModules() {
  return (
    <>
      <PageHeader title="Modules & volumes horaires (CM / TD / TP)" subtitle="Chaque module distingue son volume CM (promo complète), TD et TP (par groupe)." />
      <ModulesParFiliere onlyMine />
    </>
  );
}