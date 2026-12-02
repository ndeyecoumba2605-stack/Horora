import { useState } from 'react'

import './App.css'
const API_URL = import.meta.env.VITE_APP_URL || 'http://localhost:8000/api/v1';

function App() {
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [token, setToken] = useState(null)
  const [user, setUser] = useState(null)
  const [res, setRes] = useState(null)

  async function login(e) {
    e.preventDefault();
    const r=await fetch(`${API_URL}/auth/login`, {
      method: 'POST',
      headers: {"Accept": "application/json", "Content-Type": "application/json"},
      body: JSON.stringify({email, password})
    })
    const data=await r.json()
    setRes(data)
    if (data.token) {
      setToken(data.token)
      setRes({status: r.status, data})};
  }
  async function checkMe() {
    const r=await fetch(`${API_URL}/auth/me`, {
      headers: {"Accept": "application/json", "Content-Type": "application/json", "Authorization": `Bearer ${token}`},
    })
    setRes({status: r.status, data: await r.json()})
  }

  return (
    <div style={{ padding: 24, maxWidth: 400 }}>
      <form onSubmit={login} style={{ display: "grid", gap: 8 }}>
        <input value={email} onChange={(e) => setEmail(e.target.value)} placeholder="email" />
        <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} placeholder="password" />
        <button type="submit">Login</button>
      </form>

      {token && <button onClick={checkMe} style={{ marginTop: 8 }}>/auth/me</button>}

      {res && <pre style={{ marginTop: 12 }}>{JSON.stringify(res, null, 2)}</pre>}
    </div>
  )
  
}


export default App;
