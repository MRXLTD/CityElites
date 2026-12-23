@preconcurrency import AVFoundation
import CoreImage
import DesignSystem
import SwiftUI
import Vision

/// Checks a creator in: point the camera at their Member card, or type its
/// number; compare the face with the photo; check in. No PIN (user decision
/// 2026-12-18). Nothing changes until "Check in".
struct ScanScreen: View {
    @Environment(\.theme) private var theme
    @Environment(Session.self) private var session
    @Environment(\.openURL) private var openURL

    @State private var camera = CardCamera()
    @State private var access = AVAuthorizationStatus.notDetermined
    @State private var number = ""
    @State private var typed = false
    @State private var found: ScannedCard?
    @State private var done: Booking?
    @State private var notCard = false
    @State private var working = false
    @State private var failure: String?

    var body: some View {
        PageScrollView {
            VStack(alignment: .leading, spacing: 22) {
                if let done {
                    checkedIn(done)
                } else if let found {
                    confirm(found)
                } else {
                    scanner
                }
            }
            .padding(20)
            .padding(.bottom, 24)
        }
        .background(theme.bg)
        .scrollDismissesKeyboard(.interactively)
        .navigationTitle(found == nil ? "Scan a card" : "Check in")
        .navigationBarTitleDisplayMode(.inline)
        .task { await start() }
        .onDisappear { camera.stop() }
    }

    // MARK: - Reading the card

    @ViewBuilder
    private var scanner: some View {
        Text("Point the camera at the creator’s Member card.").foregroundStyle(theme.fgMuted)
        ZStack {
            theme.surface
            if CardCamera.isAvailable, access == .authorized {
                CameraPreview(session: camera.session)
            } else {
                VStack(spacing: 14) {
                    Image(systemName: "camera").font(.system(size: 32, weight: .light)).foregroundStyle(theme.fgMuted)
                    Text(CardCamera.isAvailable ? "Allow the camera to scan, or enter the card number." : "The camera is not available. Enter the card number instead.")
                        .font(.subheadline).foregroundStyle(theme.fgMuted).multilineTextAlignment(.center)
                    if CardCamera.isAvailable, access == .denied {
                        Button("Open Settings") { if let url = URL(string: UIApplication.openSettingsURLString) { openURL(url) } }
                            .buttonStyle(.secondaryCompact)
                    }
                }
                .padding(24)
            }
            if working { ProgressView().controlSize(.large).tint(theme.accent) }
        }
        .aspectRatio(1, contentMode: .fit)
        .clipShape(TokenShape(theme.radius.lg))
        .overlay { TokenShape(theme.radius.lg).strokeBorder(theme.border, lineWidth: 1) }
        if notCard { FormMessage("That is not a Member card. Ask the creator to open My Card.") }
        if let failure { FormMessage(failure) }

        FormGroup("Or enter the card number", hint: "The eight digits on the creator’s card.") {
            FilledField("Card number") {
                TextField("", text: $number)
                    .keyboardType(.numberPad)
                    .accessibilityLabel("Card number")
                    .onChange(of: number) {
                        let digits = String(number.filter(\.isNumber).prefix(8))
                        let shown = digits.count > 4 ? "\(digits.prefix(4)) \(digits.dropFirst(4))" : digits
                        if shown != number { number = shown }
                    }
            }
            if number.filter(\.isNumber).count == 8, !MemberCardCode.isNumber(number) {
                FormMessage("That card number is not right. Check the digits.")
            }
            Button("Find member") {
                typed = true
                Task { await find(number.filter(\.isNumber)) }
            }
            .buttonStyle(.primary)
            .disabled(working || !MemberCardCode.isNumber(number))
        }
    }

    // MARK: - Who it is

    @ViewBuilder
    private func confirm(_ card: ScannedCard) -> some View {
        person(card.member.name, card.member.imageUrl, "@\(card.member.username)", badge: card.member.badge)
        Text("Check that this is the person in front of you.")
            .font(.subheadline).foregroundStyle(theme.fgMuted).frame(maxWidth: .infinity)
        if let failure { FormMessage(failure) }
        if card.bookings.isEmpty {
            Card { Text("\(card.member.name) has no booking with you today.").foregroundStyle(theme.fg).frame(maxWidth: .infinity, alignment: .leading) }
        } else {
            SectionTitle("Today with you")
            ForEach(card.bookings) { booking in
                Card {
                    VStack(alignment: .leading, spacing: 12) {
                        Text(booking.offer.title).displayFont(20, relativeTo: .title3).foregroundStyle(theme.fg)
                        Text([booking.when, booking.partySize > 1 ? "Party of \(booking.partySize)" : nil].compactMap { $0 }.joined(separator: " · "))
                            .font(.subheadline).foregroundStyle(theme.fgMuted)
                        Button("Check in") { Task { await checkIn(booking, card.member.code) } }
                            .buttonStyle(.primary)
                            .disabled(working)
                    }
                }
            }
        }
        VStack(spacing: 12) {
            Button("Scan another") { again() }.buttonStyle(.secondary)
            NavigationLink(value: AppRoute.profile(card.member.username)) { Text("Open profile") }.buttonStyle(.secondary)
        }
    }

    @ViewBuilder
    private func checkedIn(_ booking: Booking) -> some View {
        person("\(booking.creatorName) is checked in", booking.creator.imageUrl, booking.offer.title, badge: nil)
        Image(systemName: "checkmark.circle.fill").font(.system(size: 40)).foregroundStyle(theme.positive).frame(maxWidth: .infinity)
            .accessibilityHidden(true)
        Button("Scan another") { again() }.buttonStyle(.primary)
        NavigationLink(value: AppRoute.booking(booking.code)) { Text("Open booking") }.buttonStyle(.secondary)
    }

    private func person(_ title: String, _ image: String?, _ line: String, badge: MemberCardData.Badge?) -> some View {
        VStack(spacing: 12) {
            // Large: staff compare it with the person at the door.
            Avatar(name: title, imageURL: image.flatMap(URL.init(string:)), size: 160)
            HStack(spacing: 8) {
                Text(title).displayFont(28).foregroundStyle(theme.fg).multilineTextAlignment(.center)
                StatusCrown(badge: badge)
            }
            Text(line).font(.subheadline).foregroundStyle(theme.fgMuted)
        }
        .frame(maxWidth: .infinity)
        .padding(.top, 8)
    }

    // MARK: - Doing it

    private func start() async {
        guard found == nil, done == nil else { return }
        camera.onText = { text in read(text) }
        if let drill = LaunchOptions.scanDrill {
            // CI has no camera: the same reader gets a picture of the card's inverted code.
            if let text = CardReader.drill(drill) { read(text) }
            return
        }
        guard CardCamera.isAvailable else { return }
        access = AVCaptureDevice.authorizationStatus(for: .video)
        if access == .notDetermined {
            access = await AVCaptureDevice.requestAccess(for: .video) ? .authorized : .denied
        }
        if access == .authorized { camera.start() }
    }

    private func read(_ text: String) {
        guard !working, found == nil else { return }
        guard let member = MemberCardCode.member(in: text) else {
            notCard = true
            return
        }
        typed = false
        Task { await find(member) }
    }

    private func find(_ member: String) async {
        guard !working else { return }
        working = true
        failure = nil
        notCard = false
        defer { working = false }
        do {
            found = try await HouseAPI.lookUp(member, session)
            camera.stop()
            UINotificationFeedbackGenerator().notificationOccurred(.success)
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
            // The camera stays on, but the same card is not asked for in a loop.
            try? await Task.sleep(for: .seconds(2))
        }
    }

    private func checkIn(_ booking: Booking, _ card: String) async {
        working = true
        failure = nil
        defer { working = false }
        do {
            done = try await HouseAPI.checkIn(booking, card: card, typed: typed, session)
            UINotificationFeedbackGenerator().notificationOccurred(.success)
        } catch {
            session.handle(error)
            failure = (error as? APIError)?.message ?? error.localizedDescription
        }
    }

    private func again() {
        found = nil
        done = nil
        failure = nil
        notCard = false
        number = ""
        typed = false
        if access == .authorized { camera.start() }
    }
}

// MARK: - Camera

/// The back camera, read a few times a second by CardReader.
@MainActor
final class CardCamera {
    let session = AVCaptureSession()
    var onText: ((String) -> Void)?
    private let queue = DispatchQueue(label: "card-camera")
    private var reader: FrameReader?

    static var isAvailable: Bool { AVCaptureDevice.default(for: .video) != nil }

    func start() {
        if reader == nil {
            let reader = FrameReader { [weak self] text in
                Task { @MainActor [weak self] in self?.onText?(text) }
            }
            self.reader = reader
            guard let device = AVCaptureDevice.default(for: .video), let input = try? AVCaptureDeviceInput(device: device), session.canAddInput(input) else { return }
            let output = AVCaptureVideoDataOutput()
            output.alwaysDiscardsLateVideoFrames = true
            output.setSampleBufferDelegate(reader, queue: queue)
            session.beginConfiguration()
            session.sessionPreset = .high
            session.addInput(input)
            if session.canAddOutput(output) { session.addOutput(output) }
            session.commitConfiguration()
        }
        // Starting blocks: never on the main thread.
        let session = session
        queue.async { if !session.isRunning { session.startRunning() } }
    }

    func stop() {
        let session = session
        queue.async { if session.isRunning { session.stopRunning() } }
    }
}

/// Runs on the camera's queue only.
private final class FrameReader: NSObject, AVCaptureVideoDataOutputSampleBufferDelegate, @unchecked Sendable {
    private let found: @Sendable (String) -> Void
    private var last = Date.distantPast
    private var inverted = false

    init(found: @escaping @Sendable (String) -> Void) { self.found = found }

    func captureOutput(_ output: AVCaptureOutput, didOutput sampleBuffer: CMSampleBuffer, from connection: AVCaptureConnection) {
        guard Date().timeIntervalSince(last) > 0.12, let frame = CMSampleBufferGetImageBuffer(sampleBuffer) else { return }
        last = Date()
        inverted.toggle()
        if let text = CardReader.read(CIImage(cvPixelBuffer: frame), inverted: inverted) { found(text) }
    }
}

/// Finds a QR code in a picture. The card prints it in its own ink, so a dark
/// card's code is light on dark, which iOS does not read: every other look
/// turns the picture into its negative first.
enum CardReader {
    static func read(_ image: CIImage, inverted: Bool) -> String? {
        let picture = inverted ? image.applyingFilter("CIColorInvert") : image
        #if targetEnvironment(simulator)
        // Vision's reader needs hardware the simulator does not have.
        return simpleRead(picture)
        #else
        let request = VNDetectBarcodesRequest()
        request.symbologies = [.qr]
        do {
            try VNImageRequestHandler(ciImage: picture, options: [:]).perform([request])
        } catch {
            return simpleRead(picture)
        }
        return request.results?.compactMap(\.payloadStringValue).first
        #endif
    }

    /// Core Image's own QR reader, for when Vision cannot run.
    private static func simpleRead(_ picture: CIImage) -> String? {
        CIDetector(ofType: CIDetectorTypeQRCode, context: nil, options: [CIDetectorAccuracy: CIDetectorAccuracyHigh])?
            .features(in: picture)
            .compactMap { ($0 as? CIQRCodeFeature)?.messageString }
            .first
    }

    /// A light-on-dark code with this text, read back through the same path.
    static func drill(_ text: String) -> String? {
        guard let filter = CIFilter(name: "CIQRCodeGenerator") else { return nil }
        filter.setValue(Data(text.uppercased().utf8), forKey: "inputMessage")
        guard let code = filter.outputImage?.transformed(by: CGAffineTransform(scaleX: 12, y: 12)) else { return nil }
        let ground = CIImage(color: .white).cropped(to: code.extent.insetBy(dx: -80, dy: -80))
        let dark = code.composited(over: ground).applyingFilter("CIColorInvert")
        return read(dark, inverted: false) ?? read(dark, inverted: true)
    }
}

private struct CameraPreview: UIViewRepresentable {
    let session: AVCaptureSession

    final class PreviewView: UIView {
        override class var layerClass: AnyClass { AVCaptureVideoPreviewLayer.self }
        var preview: AVCaptureVideoPreviewLayer? { layer as? AVCaptureVideoPreviewLayer }
    }

    func makeUIView(context: Context) -> PreviewView {
        let view = PreviewView()
        view.preview?.session = session
        view.preview?.videoGravity = .resizeAspectFill
        return view
    }

    func updateUIView(_ view: PreviewView, context: Context) {}
}
