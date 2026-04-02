import { useEffect, useMemo, useState } from 'react'

const api = async (url, options = {}) => {
  const response = await fetch(url, {
    headers: { 'Content-Type': 'application/json', ...(options.headers || {}) },
    credentials: 'include',
    ...options,
  })

  const data = await response.json().catch(() => ({}))
  if (!response.ok) {
    throw new Error(data.error || 'Notika kļūda.')
  }
  return data
}

const roleLabel = {
  patient: 'Pacients',
  doctor: 'Ārsts',
  admin: 'Administrators',
}

const statusLabel = {
  booked: 'Pieteikta',
  cancelled: 'Atcelta',
  completed: 'Pabeigta',
  pending: 'Gaida',
}

const statusClass = (status) => {
  if (status === 'booked') return 'status-chip booked'
  if (status === 'completed') return 'status-chip completed'
  if (status === 'cancelled') return 'status-chip cancelled'
  return 'status-chip pending'
}

const PageIntro = ({ title, subtitle }) => (
  <section className="card">
    <div className="section-title">
      <h2>{title}</h2>
    </div>
    <p>{subtitle}</p>
  </section>
)

const KpiGrid = ({ items }) => (
  <div className="kpi-grid">
    {items.map((item) => (
      <div className="kpi-card" key={item.label}>
        <h3>{item.label}</h3>
        <strong>{item.value}</strong>
      </div>
    ))}
  </div>
)

const Section = ({ title, subtitle, children, actions }) => (
  <section className="card">
    <div className="card-header">
      <div>
        <h2>{title}</h2>
        {subtitle ? <p>{subtitle}</p> : null}
      </div>
      {actions}
    </div>
    {children}
  </section>
)

const LoginForm = ({ onLogin, onSwitch }) => {
  const [form, setForm] = useState({ email: '', password: '' })
  const [error, setError] = useState('')

  const submit = async (e) => {
    e.preventDefault()
    setError('')
    try {
      const data = await api('/api/auth/login', {
        method: 'POST',
        body: JSON.stringify(form),
      })
      onLogin(data.user)
    } catch (err) {
      setError(err.message)
    }
  }

  return (
    <div className="auth-box">
      <span className="badge" style={{ marginLeft: 0 }}>Medicīnas iestādes portāls</span>
      <h1>Vizīšu pieraksta sistēma</h1>
      <p>Droši pārvaldi pierakstus, ārstu grafikus un pacientu vizītes vienotā sistēmā.</p>

      <form onSubmit={submit} className="form-grid">
        <div>
          <label>E-pasts</label>
          <input
            placeholder="Ievadi e-pastu"
            value={form.email}
            onChange={(e) => setForm({ ...form, email: e.target.value })}
          />
        </div>

        <div>
          <label>Parole</label>
          <input
            type="password"
            placeholder="Ievadi paroli"
            value={form.password}
            onChange={(e) => setForm({ ...form, password: e.target.value })}
          />
        </div>

        {error ? <div className="error">{error}</div> : null}
        <button type="submit">Pieslēgties</button>
      </form>

      <button className="link-btn" onClick={onSwitch}>Nav konta? Reģistrēties</button>

      <div className="demo-box">
        <strong>Demo piekļuve</strong>
        <div>Administrators: admin@clinic.local / Admin123!</div>
        <div>Ārsts: anna.kalnina@clinic.local / Doctor123!</div>
        <div>Pacients: ilze.ozola@clinic.local / Patient123!</div>
      </div>
    </div>
  )
}

const RegisterForm = ({ onSwitch }) => {
  const [form, setForm] = useState({ name: '', email: '', password: '' })
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')

  const submit = async (e) => {
    e.preventDefault()
    setError('')
    setMessage('')
    try {
      const data = await api('/api/auth/register', {
        method: 'POST',
        body: JSON.stringify(form),
      })
      setMessage(data.message)
      setForm({ name: '', email: '', password: '' })
    } catch (err) {
      setError(err.message)
    }
  }

  return (
    <div className="auth-box">
      <span className="badge" style={{ marginLeft: 0 }}>Pacienta profils</span>
      <h1>Pacienta reģistrācija</h1>
      <p>Izveido jaunu kontu, lai pieteiktos uz vizītēm tiešsaistē.</p>

      <form onSubmit={submit} className="form-grid">
        <div>
          <label>Vārds un uzvārds</label>
          <input
            placeholder="Ievadi vārdu un uzvārdu"
            value={form.name}
            onChange={(e) => setForm({ ...form, name: e.target.value })}
          />
        </div>

        <div>
          <label>E-pasts</label>
          <input
            placeholder="Ievadi e-pastu"
            value={form.email}
            onChange={(e) => setForm({ ...form, email: e.target.value })}
          />
        </div>

        <div>
          <label>Parole</label>
          <input
            type="password"
            placeholder="Izveido paroli"
            value={form.password}
            onChange={(e) => setForm({ ...form, password: e.target.value })}
          />
        </div>

        {error ? <div className="error">{error}</div> : null}
        {message ? <div className="success">{message}</div> : null}
        <button type="submit">Reģistrēties</button>
      </form>

      <button className="link-btn" onClick={onSwitch}>Atpakaļ uz pieslēgšanos</button>
    </div>
  )
}

const Table = ({ columns, rows }) => (
  <div className="table-wrapper">
    <table>
      <thead>
        <tr>{columns.map((column) => <th key={column.key}>{column.label}</th>)}</tr>
      </thead>
      <tbody>
        {rows.length === 0 ? (
          <tr><td colSpan={columns.length}>Nav datu.</td></tr>
        ) : rows.map((row, idx) => (
          <tr key={row.id ?? idx}>
            {columns.map((column) => (
              <td key={column.key}>
                {column.render ? column.render(row) : row[column.key]}
              </td>
            ))}
          </tr>
        ))}
      </tbody>
    </table>
  </div>
)

const PatientDashboard = ({ user }) => {
  const [doctors, setDoctors] = useState([])
  const [appointments, setAppointments] = useState([])
  const [selectedDoctor, setSelectedDoctor] = useState('')
  const [availableSlots, setAvailableSlots] = useState([])
  const [form, setForm] = useState({ doctor_id: '', appointment_date: '', appointment_time: '', notes: '' })
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')

  const refresh = async () => {
    const [doctorData, appointmentData] = await Promise.all([
      api('/api/doctors'),
      api('/api/appointments/my'),
    ])
    setDoctors(doctorData.doctors)
    setAppointments(appointmentData.appointments)
  }

  useEffect(() => { refresh() }, [])

  useEffect(() => {
    const loadSlots = async () => {
      if (!selectedDoctor || !form.appointment_date) {
        setAvailableSlots([])
        setForm((prev) => ({ ...prev, appointment_time: '' }))
        return
      }

      try {
        const data = await api(`/api/doctors/${selectedDoctor}/available-slots?date=${form.appointment_date}`)
        setAvailableSlots(data.slots || [])
        setForm((prev) => ({
          ...prev,
          appointment_time: (data.slots || []).includes(prev.appointment_time) ? prev.appointment_time : '',
        }))
      } catch {
        setAvailableSlots([])
      }
    }
    loadSlots()
  }, [selectedDoctor, form.appointment_date])

  const submit = async (e) => {
    e.preventDefault()
    setError('')
    setMessage('')
    try {
      await api('/api/appointments', { method: 'POST', body: JSON.stringify(form) })
      setMessage('Vizīte veiksmīgi pieteikta.')
      setForm({ doctor_id: '', appointment_date: '', appointment_time: '', notes: '' })
      setSelectedDoctor('')
      setAvailableSlots([])
      refresh()
    } catch (err) {
      setError(err.message)
    }
  }

  const cancelAppointment = async (id) => {
    await api(`/api/appointments/${id}`, { method: 'DELETE' })
    refresh()
  }

  return (
    <div className="dashboard-grid">
      <PageIntro
        title="Pacienta panelis"
        subtitle={`Sveika, ${user.name}. Šeit vari pieteikt jaunu vizīti, apskatīt ārstus un pārvaldīt savus pierakstus.`}
      />

      <KpiGrid
        items={[
          { label: 'Manas vizītes', value: appointments.length },
          { label: 'Pieejamie ārsti', value: doctors.length },
          { label: 'Brīvie sloti', value: availableSlots.length },
        ]}
      />

      <Section
        title="Pieteikt jaunu vizīti"
        subtitle="Izvēlies ārstu un datumu. Pēc tam sistēma parādīs tikai brīvos apaļos laikus."
      >
        <form className="form-grid" onSubmit={submit}>
          <div>
            <label>Ārsts</label>
            <select
              value={form.doctor_id}
              onChange={(e) => {
                const doctorId = e.target.value
                setSelectedDoctor(doctorId)
                setForm((prev) => ({ ...prev, doctor_id: doctorId, appointment_time: '' }))
              }}
            >
              <option value="">Izvēlies ārstu</option>
              {doctors.map((doctor) => (
                <option key={doctor.id} value={doctor.id}>{doctor.name} — {doctor.specialization}</option>
              ))}
            </select>
          </div>

          <div>
            <label>Datums</label>
            <input
              type="date"
              value={form.appointment_date}
              onChange={(e) => setForm({ ...form, appointment_date: e.target.value, appointment_time: '' })}
            />
          </div>

          <div>
            <label>Laiks</label>
            <select
              value={form.appointment_time}
              onChange={(e) => setForm({ ...form, appointment_time: e.target.value })}
              disabled={!availableSlots.length}
            >
              <option value="">
                {availableSlots.length ? 'Izvēlies pieejamo laiku' : 'Vispirms izvēlies ārstu un datumu'}
              </option>
              {availableSlots.map((slot) => (
                <option key={slot} value={slot}>{slot.slice(0, 5)}</option>
              ))}
            </select>
          </div>

          <div>
            <label>Piezīmes</label>
            <input
              placeholder="Papildu informācija vizītei"
              value={form.notes}
              onChange={(e) => setForm({ ...form, notes: e.target.value })}
            />
          </div>

          {error ? <div className="error">{error}</div> : null}
          {message ? <div className="success">{message}</div> : null}
          <button type="submit">Pieteikt vizīti</button>
        </form>

        <div className="small-note">
          <strong>Slotu sistēma</strong>
          <div>Vizīti var pieteikt tikai apaļajos laikos, ko nosaka ārsta grafiks, piemēram 11:00, 11:30 vai 12:00.</div>
        </div>
      </Section>

      <Section title="Manas vizītes" subtitle="Pārskats par visiem pacienta pierakstiem.">
        <Table
          columns={[
            { key: 'appointment_date', label: 'Datums' },
            { key: 'appointment_time', label: 'Laiks', render: (row) => row.appointment_time.slice(0, 5) },
            { key: 'doctor_name', label: 'Ārsts' },
            { key: 'specialization', label: 'Specializācija' },
            {
              key: 'status',
              label: 'Statuss',
              render: (row) => (
                <span className={statusClass(row.status)}>{statusLabel[row.status] || row.status}</span>
              ),
            },
            {
              key: 'action',
              label: 'Darbība',
              render: (row) => row.status === 'booked' ? <button onClick={() => cancelAppointment(row.id)}>Atcelt</button> : '—',
            },
          ]}
          rows={appointments}
        />
      </Section>
    </div>
  )
}

const DoctorDashboard = ({ user }) => {
  const [appointments, setAppointments] = useState([])
  const [schedules, setSchedules] = useState([])
  const [form, setForm] = useState({ schedule_date: '', time_from: '', time_to: '', slot_minutes: '30' })
  const [message, setMessage] = useState('')

  const refresh = async () => {
    const [appointmentData, scheduleData] = await Promise.all([
      api('/api/doctor/appointments'),
      api('/api/doctor/schedules'),
    ])
    setAppointments(appointmentData.appointments)
    setSchedules(scheduleData.schedules)
  }

  useEffect(() => { refresh() }, [])

  const saveSchedule = async (e) => {
    e.preventDefault()
    await api('/api/doctor/schedules', { method: 'POST', body: JSON.stringify({ ...form, slot_minutes: Number(form.slot_minutes) }) })
    setMessage('Grafika ieraksts saglabāts.')
    setForm({ schedule_date: '', time_from: '', time_to: '', slot_minutes: '30' })
    refresh()
  }

  const deleteSchedule = async (id) => {
    await api(`/api/doctor/schedules/${id}`, { method: 'DELETE' })
    refresh()
  }

  return (
    <div className="dashboard-grid">
      <PageIntro
        title="Ārsta panelis"
        subtitle={`${user.name} var pārvaldīt darba grafiku un apskatīt pacientu pierakstus.`}
      />

      <KpiGrid
        items={[
          { label: 'Vizītes', value: appointments.length },
          { label: 'Grafika ieraksti', value: schedules.length },
        ]}
      />

      <Section title="Pievienot grafika ierakstu" subtitle="Norādi pieņemšanas dienu, laika intervālu un slota garumu.">
        <form className="form-grid" onSubmit={saveSchedule}>
          <div>
            <label>Datums</label>
            <input type="date" value={form.schedule_date} onChange={(e) => setForm({ ...form, schedule_date: e.target.value })} />
          </div>

          <div>
            <label>No</label>
            <input type="time" value={form.time_from} onChange={(e) => setForm({ ...form, time_from: e.target.value })} />
          </div>

          <div>
            <label>Līdz</label>
            <input type="time" value={form.time_to} onChange={(e) => setForm({ ...form, time_to: e.target.value })} />
          </div>

          <div>
            <label>Vizītes garums</label>
            <select value={form.slot_minutes} onChange={(e) => setForm({ ...form, slot_minutes: e.target.value })}>
              <option value="30">30 minūtes</option>
              <option value="60">60 minūtes</option>
            </select>
          </div>

          <button type="submit">Saglabāt</button>
          {message ? <div className="success">{message}</div> : null}
        </form>
      </Section>

      <Section title="Mans grafiks" subtitle="Visi ārsta pieejamie darba laiki un slota garums.">
        <Table
          columns={[
            { key: 'schedule_date', label: 'Datums' },
            { key: 'time_from', label: 'No', render: (row) => row.time_from.slice(0, 5) },
            { key: 'time_to', label: 'Līdz', render: (row) => row.time_to.slice(0, 5) },
            { key: 'slot_minutes', label: 'Slots', render: (row) => `${row.slot_minutes} min` },
            { key: 'action', label: 'Darbība', render: (row) => <button onClick={() => deleteSchedule(row.id)}>Dzēst</button> },
          ]}
          rows={schedules}
        />
      </Section>

      <Section title="Pacientu vizītes" subtitle="Pārskats par pacientiem, kas pieteikti pie ārsta.">
        <Table
          columns={[
            { key: 'appointment_date', label: 'Datums' },
            { key: 'appointment_time', label: 'Laiks', render: (row) => row.appointment_time.slice(0, 5) },
            { key: 'patient_name', label: 'Pacients' },
            { key: 'patient_email', label: 'E-pasts' },
            { key: 'status', label: 'Statuss', render: (row) => <span className={statusClass(row.status)}>{statusLabel[row.status] || row.status}</span> },
          ]}
          rows={appointments}
        />
      </Section>
    </div>
  )
}

const AdminDashboard = ({ user }) => {
  const [users, setUsers] = useState([])
  const [appointments, setAppointments] = useState([])
  const [form, setForm] = useState({ name: '', email: '', password: '', specialization: '' })
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')

  const refresh = async () => {
    const [usersData, appointmentsData] = await Promise.all([
      api('/api/admin/users'),
      api('/api/admin/appointments'),
    ])
    setUsers(usersData.users)
    setAppointments(appointmentsData.appointments)
  }

  useEffect(() => { refresh() }, [])

  const createDoctor = async (e) => {
    e.preventDefault()
    setError('')
    setMessage('')
    try {
      await api('/api/admin/doctors', { method: 'POST', body: JSON.stringify(form) })
      setMessage('Ārsts veiksmīgi pievienots.')
      setForm({ name: '', email: '', password: '', specialization: '' })
      refresh()
    } catch (err) {
      setError(err.message)
    }
  }

  const deleteAppointment = async (id) => {
    await api(`/api/appointments/${id}`, { method: 'DELETE' })
    refresh()
  }

  return (
    <div className="dashboard-grid">
      <PageIntro
        title="Administratora panelis"
        subtitle={`${user.name} pārvalda ārstus, lietotājus un visas sistēmas vizītes.`}
      />

      <KpiGrid
        items={[
          { label: 'Lietotāji sistēmā', value: users.length },
          { label: 'Visas vizītes', value: appointments.length },
        ]}
      />

      <Section title="Pievienot ārstu" subtitle="Izveido jaunu ārsta kontu ar specializāciju.">
        <form className="form-grid" onSubmit={createDoctor}>
          <div>
            <label>Vārds un uzvārds</label>
            <input placeholder="Ievadi ārsta vārdu" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
          </div>

          <div>
            <label>E-pasts</label>
            <input placeholder="Ievadi e-pastu" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} />
          </div>

          <div>
            <label>Parole</label>
            <input type="password" placeholder="Izveido paroli" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} />
          </div>

          <div>
            <label>Specializācija</label>
            <input placeholder="Piemēram, ģimenes ārsts" value={form.specialization} onChange={(e) => setForm({ ...form, specialization: e.target.value })} />
          </div>

          {error ? <div className="error">{error}</div> : null}
          {message ? <div className="success">{message}</div> : null}
          <button type="submit">Pievienot ārstu</button>
        </form>
      </Section>

      <Section title="Lietotāji sistēmā" subtitle="Visu lietotāju pārskats pēc lomām.">
        <Table
          columns={[
            { key: 'name', label: 'Vārds' },
            { key: 'email', label: 'E-pasts' },
            { key: 'role', label: 'Loma', render: (row) => <span className="badge" style={{ marginLeft: 0 }}>{roleLabel[row.role] || row.role}</span> },
            { key: 'created_at', label: 'Izveidots' },
          ]}
          rows={users}
        />
      </Section>

      <Section title="Visas vizītes" subtitle="Administrators var apskatīt un dzēst jebkuru pierakstu.">
        <Table
          columns={[
            { key: 'appointment_date', label: 'Datums' },
            { key: 'appointment_time', label: 'Laiks', render: (row) => row.appointment_time.slice(0, 5) },
            { key: 'patient_name', label: 'Pacients' },
            { key: 'doctor_name', label: 'Ārsts' },
            { key: 'specialization', label: 'Specializācija' },
            { key: 'status', label: 'Statuss', render: (row) => <span className={statusClass(row.status)}>{statusLabel[row.status] || row.status}</span> },
            { key: 'action', label: 'Darbība', render: (row) => <button onClick={() => deleteAppointment(row.id)}>Dzēst</button> },
          ]}
          rows={appointments}
        />
      </Section>
    </div>
  )
}

export default function App() {
  const [user, setUser] = useState(null)
  const [view, setView] = useState('login')
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    api('/api/auth/me')
      .then((data) => {
        setUser(data.user)
      })
      .finally(() => setLoading(false))
  }, [])

  const logout = async () => {
    await api('/api/auth/logout', { method: 'POST' })
    setUser(null)
    setView('login')
  }

  const dashboard = useMemo(() => {
    if (!user) return null
    if (user.role === 'patient') return <PatientDashboard user={user} />
    if (user.role === 'doctor') return <DoctorDashboard user={user} />
    return <AdminDashboard user={user} />
  }, [user])

  if (loading) return <div className="centered">Notiek ielāde...</div>

  if (!user) {
    return view === 'login'
      ? <LoginForm onLogin={setUser} onSwitch={() => setView('register')} />
      : <RegisterForm onSwitch={() => setView('login')} />
  }

  return (
    <div className="app-shell">
      <header className="topbar">
        <div>
          <strong>{user.name}</strong>
          <span className="badge">{roleLabel[user.role] || user.role}</span>
        </div>
        <button onClick={logout}>Izrakstīties</button>
      </header>
      <main>{dashboard}</main>
    </div>
  )
}
