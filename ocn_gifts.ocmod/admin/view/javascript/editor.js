(() => {
  const form = document.querySelector('[data-rule-editor]')
  if (!form) return
  const buttons = form.querySelectorAll('[data-pane]')
  for (const button of buttons) {
    button.addEventListener('click', () => {
      for (const other of buttons) {
        other.classList.toggle('active', other === button)
        other.setAttribute('aria-pressed', String(other === button))
      }
      for (const panel of form.querySelectorAll('[data-rule-panel]')) {
        panel.hidden = panel.id !== button.dataset.pane
      }
    })
  }

  for (const field of form.querySelectorAll('[data-product-search]')) {
    const output = field.parentElement.querySelector('input[type=hidden]')
    const list = field.list
    let timer
    field.addEventListener('input', () => {
      clearTimeout(timer)
      const term = field.value.trim()
      const id = term.match(/^(\d+)(?: · .+)?$/)
      output.value = id?.[1] || '0'
      if (!term || id) return
      timer = setTimeout(async () => {
        try {
          const url = new URL(form.dataset.autocomplete, document.baseURI)
          url.searchParams.set('filter_name', term)
          const res = await fetch(url)
          const items = await res.json()
          if (term !== field.value.trim() || !Array.isArray(items)) return
          list.replaceChildren(...items.map(item => {
            const option = document.createElement('option')
            option.value = item.product_id + ' · ' + item.name
            return option
          }))
        } catch {
          list.replaceChildren() // Numeric product IDs still work without search access.
        }
      }, 220)
    })
  }
})()
