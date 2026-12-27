import { Link, Route, Routes } from 'react-router-dom'

function HomePage() {
  return (
    <main className="home">
      <p className="eyebrow">Épargne Mobile Money</p>
      <h1>Carte de Pointage</h1>
      <p>
        Le socle technique est en place. Les parcours d’inscription, de cartes et de paiements
        seront ajoutés dans les prochaines phases.
      </p>
      <nav aria-label="Accès rapides">
        <a href="/api/health">Santé de l’API</a>
        <a href="/admin">Administration</a>
      </nav>
    </main>
  )
}

function NotFoundPage() {
  return (
    <main className="home">
      <h1>Page introuvable</h1>
      <p>
        Cette page n’existe pas. <Link to="/">Retour à l’accueil</Link>
      </p>
    </main>
  )
}

export function App() {
  return (
    <Routes>
      <Route path="/" element={<HomePage />} />
      <Route path="*" element={<NotFoundPage />} />
    </Routes>
  )
}
