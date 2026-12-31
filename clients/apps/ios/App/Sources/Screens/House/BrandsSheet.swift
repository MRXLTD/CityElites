import DesignSystem
import SwiftUI

/// The brands of one login: change over, or open another (user decision
/// 2026-12-25). Another brand gets fresh pages, as a login does.
struct BrandsSheet: View {
    @Environment(\.theme) private var theme
    @Environment(\.dismiss) private var dismiss
    @Environment(Session.self) private var session
    @State private var adds = false
    @State private var name = ""
    @State private var working = false
    @State private var failure: String?
    @FocusState private var naming: Bool

    private var typed: String { name.trimmingCharacters(in: .whitespacesAndNewlines) }

    var body: some View {
        NavigationStack {
            PageScrollView {
                VStack(alignment: .leading, spacing: 20) {
                    if let failure { FormMessage(failure) }
                    if adds { form } else { list }
                }
                .padding(20)
            }
            .topGlass()
            .background(theme.bg)
            .foregroundStyle(theme.fg)
            .navigationTitle(adds ? tr("Add another brand") : tr("Your brands"))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) {
                    Button(adds ? tr("Back") : tr("Close")) {
                        failure = nil
                        if adds { adds = false } else { dismiss() }
                    }
                }
            }
        }
        .presentationDetents([.medium, .large])
    }

    @ViewBuilder
    private var list: some View {
        let brands = session.shown?.brands ?? []
        VStack(spacing: 0) {
            ForEach(brands) { brand in
                if brand != brands.first { Divider().overlay(theme.border).padding(.leading, 74) }
                row(brand)
            }
        }
        .background(theme.surface, in: TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
        .disabled(working)
        Button { adds = true } label: { Label(tr("Add another brand"), systemImage: "plus") }
            .buttonStyle(.secondary)
            .disabled(working)
    }

    private func row(_ brand: Me.Brand) -> some View {
        Button {
            if brand.current { dismiss() } else { change { try await session.choose(brand.code) } }
        } label: {
            HStack(spacing: 14) {
                Avatar(name: brand.name, imageURL: brand.imageUrl.url, size: 44)
                VStack(alignment: .leading, spacing: 3) {
                    Text(brand.name).lineLimit(1)
                    if brand.current { Text(tr("Shown now")).font(.footnote).foregroundStyle(theme.fgMuted) }
                }
                Spacer(minLength: 8)
                if brand.paused { StatusPill(tr("Paused"), tone: .warning) } else if brand.waiting { StatusPill(tr("Being reviewed"), tone: .warning) }
                if brand.current {
                    Image(systemName: "checkmark").font(.body.weight(.semibold)).foregroundStyle(theme.accent)
                } else {
                    Image(systemName: "chevron.right").font(.footnote.weight(.semibold)).foregroundStyle(theme.fgSubtle)
                }
            }
            .padding(.horizontal, 16)
            .padding(.vertical, 10)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(brand.current ? .isSelected : [])
    }

    @ViewBuilder
    private var form: some View {
        Text(tr("It has its own profile, team, bookings and plan. We look at it first, as with the one you have."))
            .foregroundStyle(theme.fgMuted)
        FilledField(tr("Business name")) {
            TextField("", text: $name)
                .textContentType(.organizationName)
                .focused($naming)
                .accessibilityLabel(tr("Business name"))
        }
        .onAppear { naming = true }
        Button { change { try await session.open(brand: typed) } } label: {
            if working { ProgressView().tint(theme.actionFg) } else { Text(tr("Continue")) }
        }
        .buttonStyle(.primary)
        .disabled(working || typed.count < 2)
    }

    private func change(_ call: @escaping @MainActor () async throws -> Me) {
        guard !working else { return }
        working = true
        failure = nil
        Task {
            do {
                let me = try await call()
                // Closed first: the other brand's pages take the place of the one this lies on.
                dismiss()
                try? await Task.sleep(for: .milliseconds(450))
                session.update(me)
            } catch {
                working = false
                session.handle(error)
                failure = error.localizedDescription
            }
        }
    }
}

/// On the pages between the login and the app: one brand may be shut or
/// unfinished while another is open.
struct ChangeBrand: View {
    @Environment(Session.self) private var session
    @State private var opens = false

    var body: some View {
        if (session.shown?.brands?.count ?? 0) > 1 {
            Button(tr("Change brand")) { opens = true }
                .frame(minHeight: 44)
                .sheet(isPresented: $opens) { BrandsSheet() }
        }
    }
}
