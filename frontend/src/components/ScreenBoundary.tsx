import { Component, type ReactNode } from 'react'

export class ScreenBoundary extends Component<{children: ReactNode}, {failed: boolean}> {
  state = {failed: false}
  static getDerivedStateFromError() { return {failed: true} }
  render() {
    if (!this.state.failed) return this.props.children
    return <section className="settlement-card" role="alert">
      <h2>Chưa mở được màn hình này</h2>
      <button className="secondary-button" onClick={() => location.reload()}>Tải lại</button>
    </section>
  }
}
