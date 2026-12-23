// swift-tools-version: 6.0
import PackageDescription

// The iOS design system: tokens generated from the web's token files
// (clients/packages/tokens), the theme, glass, type and shared components.
// Screens use only what this package offers; iOS version checks live here.
let package = Package(
    name: "DesignSystem",
    platforms: [.iOS(.v17)],
    products: [
        .library(name: "DesignSystem", targets: ["DesignSystem"]),
    ],
    targets: [
        .target(
            name: "DesignSystem",
            resources: [.copy("Resources/Fonts"), .process("Resources/Brand.xcassets")]
        ),
    ]
)
